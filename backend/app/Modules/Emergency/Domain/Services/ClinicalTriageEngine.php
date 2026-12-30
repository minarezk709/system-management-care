<?php

declare(strict_types=1);

namespace App\Modules\Emergency\Domain\Services;

/**
 * Deterministic-First Clinical Triage Engine (Zero LLM Hallucination).
 * Implements RCP NEWS2 (Scale 1 & Scale 2 COPD), qSOFA Sepsis-3, BE-FAST Stroke, ACS, and ESI 1-5.
 */
final class ClinicalTriageEngine
{
    /**
     * @param  array{
     *   respiratory_rate: int,
     *   spo2_pct: int,
     *   on_supplemental_o2?: bool,
     *   spo2_scale?: int,
     *   systolic_bp: int,
     *   heart_rate: int,
     *   temperature_c: float,
     *   consciousness?: string,
     *   requires_lifesaving_intervention?: bool,
     *   expected_resources?: int,
     *   be_fast_positive?: bool,
     *   acs_chest_pain?: bool,
     *   severe_pain_or_distress?: bool
     * }  $input
     * @return array{
     *   news2_score: int,
     *   news2_risk_band: string,
     *   has_single_red_parameter: bool,
     *   qsofa_score: int,
     *   sepsis_alert: bool,
     *   stroke_alert: bool,
     *   acs_alert: bool,
     *   esi_level: int,
     *   breakdown: array<string, int>
     * }
     */
    public function evaluate(array $input): array
    {
        $rr = $input['respiratory_rate'];
        $spo2 = $input['spo2_pct'];
        $onO2 = (bool) ($input['on_supplemental_o2'] ?? false);
        $scale = ($input['spo2_scale'] ?? 1) === 2 ? 2 : 1;
        $sbp = $input['systolic_bp'];
        $hr = $input['heart_rate'];
        $temp = (float) $input['temperature_c'];
        $avpu = strtoupper($input['consciousness'] ?? 'A'); // A | C | V | P | U

        $rrScore = match (true) {
            $rr <= 8 || $rr >= 25 => 3,
            $rr >= 21 => 2,
            $rr <= 11 => 1,
            default => 0,
        };

        if ($scale === 2) {
            $spo2Score = match (true) {
                $spo2 <= 83 => 3,
                $spo2 <= 85 => 2,
                $spo2 <= 87 => 1,
                $spo2 <= 92 => 0,
                ! $onO2 => 0,
                $spo2 <= 94 => 1,
                $spo2 <= 96 => 2,
                default => 3,
            };
        } else {
            $spo2Score = match (true) {
                $spo2 <= 91 => 3,
                $spo2 <= 93 => 2,
                $spo2 <= 95 => 1,
                default => 0,
            };
        }

        $o2Score = $onO2 ? 2 : 0;

        $sbpScore = match (true) {
            $sbp <= 90 || $sbp >= 220 => 3,
            $sbp <= 100 => 2,
            $sbp <= 110 => 1,
            default => 0,
        };

        $hrScore = match (true) {
            $hr <= 40 || $hr >= 131 => 3,
            $hr >= 111 => 2,
            $hr <= 50 || $hr >= 91 => 1,
            default => 0,
        };

        $tempScore = match (true) {
            $temp <= 35.0 => 3,
            $temp >= 39.1 => 2,
            $temp <= 36.0 || $temp >= 38.1 => 1,
            default => 0,
        };

        $avpuScore = $avpu === 'A' ? 0 : 3;

        $breakdown = [
            'respiratory_rate' => $rrScore,
            'spo2' => $spo2Score,
            'supplemental_o2' => $o2Score,
            'systolic_bp' => $sbpScore,
            'heart_rate' => $hrScore,
            'temperature' => $tempScore,
            'consciousness' => $avpuScore,
        ];

        $news2 = array_sum($breakdown);
        $hasRedParam = max($breakdown) >= 3;

        $riskBand = match (true) {
            $news2 >= 7 => 'high',
            $news2 >= 5 => 'medium',
            $hasRedParam => 'low_medium',
            default => 'low',
        };

        // qSOFA (Sepsis-3)
        $qsofa = ($rr >= 22 ? 1 : 0) + ($sbp <= 100 ? 1 : 0) + ($avpu !== 'A' ? 1 : 0);
        $sepsisAlert = $qsofa >= 2;
        $strokeAlert = (bool) ($input['be_fast_positive'] ?? false);
        $acsAlert = (bool) ($input['acs_chest_pain'] ?? false);

        // ESI 1-5 Deterministic Acuity
        $lifesaving = (bool) ($input['requires_lifesaving_intervention'] ?? false);
        $severeDistress = (bool) ($input['severe_pain_or_distress'] ?? false);
        $resources = max(0, (int) ($input['expected_resources'] ?? 1));

        $esiLevel = match (true) {
            $lifesaving || $avpu === 'U' || $avpu === 'P' || $spo2 < 85 || $sbp < 70 => 1,
            $news2 >= 7 || $sepsisAlert || $strokeAlert || $acsAlert || $severeDistress || $avpu === 'C' || $avpu === 'V' => 2,
            $resources >= 2 || $news2 >= 5 => 3,
            $resources === 1 => 4,
            default => 5,
        };

        return [
            'news2_score' => $news2,
            'news2_risk_band' => $riskBand,
            'has_single_red_parameter' => $hasRedParam,
            'qsofa_score' => $qsofa,
            'sepsis_alert' => $sepsisAlert,
            'stroke_alert' => $strokeAlert,
            'acs_alert' => $acsAlert,
            'esi_level' => $esiLevel,
            'breakdown' => $breakdown,
        ];
    }
}
