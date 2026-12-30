<?php

declare(strict_types=1);

use App\Modules\Emergency\Domain\Services\ClinicalTriageEngine;

test('ClinicalTriageEngine Golden Vector: Sepsis-3 qSOFA >= 2 and High NEWS2 escalates to ESI-2', function (): void {
    $engine = new ClinicalTriageEngine;
    $res = $engine->evaluate([
        'respiratory_rate' => 26, // +3 NEWS2, +1 qSOFA
        'spo2_pct' => 91,         // +3 NEWS2 (Scale 1)
        'on_supplemental_o2' => true, // +2
        'systolic_bp' => 94,      // +2 NEWS2, +1 qSOFA
        'heart_rate' => 118,      // +2
        'temperature_c' => 39.2,  // +2
        'consciousness' => 'C',   // +3 NEWS2, +1 qSOFA
    ]);

    expect($res['news2_score'])->toBe(17)
        ->and($res['news2_risk_band'])->toBe('high')
        ->and($res['qsofa_score'])->toBe(3)
        ->and($res['sepsis_alert'])->toBeTrue()
        ->and($res['esi_level'])->toBe(2);
});

test('ClinicalTriageEngine Golden Vector: NEWS2 Scale 2 COPD scores SpO2 90% as 0 and 97% on O2 as 3', function (): void {
    $engine = new ClinicalTriageEngine;

    $targetCopd = $engine->evaluate([
        'respiratory_rate' => 16,
        'spo2_pct' => 90,
        'spo2_scale' => 2,
        'on_supplemental_o2' => false,
        'systolic_bp' => 120,
        'heart_rate' => 76,
        'temperature_c' => 36.8,
        'consciousness' => 'A',
        'expected_resources' => 0,
    ]);

    $overOxygenatedCopd = $engine->evaluate([
        'respiratory_rate' => 16,
        'spo2_pct' => 97,
        'spo2_scale' => 2,
        'on_supplemental_o2' => true,
        'systolic_bp' => 120,
        'heart_rate' => 76,
        'temperature_c' => 36.8,
        'consciousness' => 'A',
    ]);

    expect($targetCopd['breakdown']['spo2'])->toBe(0)
        ->and($targetCopd['news2_score'])->toBe(0)
        ->and($targetCopd['esi_level'])->toBe(5)
        ->and($overOxygenatedCopd['breakdown']['spo2'])->toBe(3)
        ->and($overOxygenatedCopd['has_single_red_parameter'])->toBeTrue();
});

test('ClinicalTriageEngine Golden Vector: Unresponsive or lifesaving intervention forces ESI-1', function (): void {
    $engine = new ClinicalTriageEngine;
    $res = $engine->evaluate([
        'respiratory_rate' => 7,
        'spo2_pct' => 82,
        'systolic_bp' => 68,
        'heart_rate' => 138,
        'temperature_c' => 36.0,
        'consciousness' => 'U',
        'requires_lifesaving_intervention' => true,
    ]);

    expect($res['esi_level'])->toBe(1);
});
