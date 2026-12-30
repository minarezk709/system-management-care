import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { AlertOctagon, Siren } from 'lucide-react';
import { apiClient, type DepartmentDto } from '../../shared/api/client';
import { Bdi } from '../../shared/components/Bdi';

interface ErBoardRow {
  public_id: string;
  arrival_mode: string;
  is_trauma: boolean;
  esi_level: number;
  news2_score: number;
  news2_risk_band: string;
  qsofa_score: number;
  sepsis_alert: boolean;
  stroke_alert: boolean;
  acs_alert: boolean;
  disposition: string;
  encounter_number: string;
  patient_mrn: string;
  patient_name_ar: string;
  is_anonymous: boolean;
}

const ESI_COLORS: Record<number, string> = {
  1: 'bg-red-600 text-white',
  2: 'bg-orange-600 text-white',
  3: 'bg-amber-500 text-slate-950',
  4: 'bg-emerald-600 text-white',
  5: 'bg-sky-600 text-white',
};

export function EmergencyPage() {
  const { i18n } = useTranslation();
  const queryClient = useQueryClient();
  const isAr = i18n.language === 'ar';

  const [deptId, setDeptId] = useState('');
  const [complaint, setComplaint] = useState('');
  const [rr, setRr] = useState(24);
  const [spo2, setSpo2] = useState(91);
  const [sbp, setSbp] = useState(95);
  const [hr, setHr] = useState(118);
  const [temp, setTemp] = useState(38.7);
  const [consciousness, setConsciousness] = useState('C');
  const [beFast, setBeFast] = useState(false);
  const [acs, setAcs] = useState(false);

  const boardQuery = useQuery({
    queryKey: ['er-board'],
    queryFn: async () => (await apiClient.get<{ data: ErBoardRow[] }>('/er/board')).data.data,
  });

  const deptsQuery = useQuery({
    queryKey: ['departments'],
    queryFn: async () => (await apiClient.get<{ data: DepartmentDto[] }>('/departments')).data.data,
  });

  const intake = useMutation({
    mutationFn: async () =>
      apiClient.post('/er/intake', {
        department_public_id: deptId || deptsQuery.data?.[0]?.public_id,
        arrival_mode: 'ambulance',
        chief_complaint: complaint || 'Acute emergency presentation',
        respiratory_rate: rr,
        spo2_pct: spo2,
        systolic_bp: sbp,
        heart_rate: hr,
        temperature_c: temp,
        consciousness,
        be_fast_positive: beFast,
        acs_chest_pain: acs,
      }),
    onSuccess: () => {
      setComplaint('');
      void queryClient.invalidateQueries({ queryKey: ['er-board'] });
    },
  });

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    intake.mutate();
  };

  return (
    <div className="space-y-6">
      <h1 className="text-xl font-bold flex items-center gap-2">
        <Siren className="h-5 w-5 text-[var(--clinical-critical)]" />
        <span>{isAr ? 'لوحة الطوارئ والفرز الحتمي (ESI / NEWS2 / qSOFA / BE-FAST)' : 'Emergency Department & Deterministic Triage'}</span>
      </h1>

      <form
        onSubmit={onSubmit}
        className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-4"
      >
        <div className="text-sm font-semibold">
          {isAr ? 'استقبال حالة طوارئ فورية (يدعم مجهول الهوية) + تقييم الفرز' : 'Rapid ER Intake (Anonymous Supported) & Triage'}
        </div>
        <div className="grid grid-cols-2 md:grid-cols-6 gap-3 text-xs">
          <label className="space-y-1 col-span-2">
            <span>{isAr ? 'قسم الطوارئ' : 'ER Department'}</span>
            <select
              value={deptId || deptsQuery.data?.[0]?.public_id || ''}
              onChange={(e) => setDeptId(e.target.value)}
              className="w-full px-2.5 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)]"
            >
              {deptsQuery.data?.map((d) => (
                <option key={d.public_id} value={d.public_id}>
                  {isAr ? d.name_ar : d.name_en}
                </option>
              ))}
            </select>
          </label>
          <label className="space-y-1">
            <span>RR (/min)</span>
            <input type="number" value={rr} onChange={(e) => setRr(Number(e.target.value))} className="w-full px-2.5 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] tabular-nums" />
          </label>
          <label className="space-y-1">
            <span>SpO2 (%)</span>
            <input type="number" value={spo2} onChange={(e) => setSpo2(Number(e.target.value))} className="w-full px-2.5 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] tabular-nums" />
          </label>
          <label className="space-y-1">
            <span>SBP (mmHg)</span>
            <input type="number" value={sbp} onChange={(e) => setSbp(Number(e.target.value))} className="w-full px-2.5 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] tabular-nums" />
          </label>
          <label className="space-y-1">
            <span>HR (bpm)</span>
            <input type="number" value={hr} onChange={(e) => setHr(Number(e.target.value))} className="w-full px-2.5 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] tabular-nums" />
          </label>
          <label className="space-y-1">
            <span>Temp (°C)</span>
            <input type="number" step="0.1" value={temp} onChange={(e) => setTemp(Number(e.target.value))} className="w-full px-2.5 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] tabular-nums" />
          </label>
          <label className="space-y-1">
            <span>AVPU</span>
            <select value={consciousness} onChange={(e) => setConsciousness(e.target.value)} className="w-full px-2.5 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)]">
              <option value="A">Alert (A)</option>
              <option value="C">New Confusion (C)</option>
              <option value="V">Voice (V)</option>
              <option value="P">Pain (P)</option>
              <option value="U">Unresponsive (U)</option>
            </select>
          </label>
          <input
            placeholder={isAr ? 'الشكوى الرئيسية' : 'Chief Complaint'}
            value={complaint}
            onChange={(e) => setComplaint(e.target.value)}
            className="col-span-2 px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] self-end"
          />
          <label className="inline-flex items-center gap-1.5 self-end pb-2">
            <input type="checkbox" checked={beFast} onChange={(e) => setBeFast(e.target.checked)} />
            <span>BE-FAST (+)</span>
          </label>
          <label className="inline-flex items-center gap-1.5 self-end pb-2">
            <input type="checkbox" checked={acs} onChange={(e) => setAcs(e.target.checked)} />
            <span>ACS Chest Pain</span>
          </label>
        </div>
        <button
          type="submit"
          disabled={intake.isPending}
          className="px-5 py-2 rounded-lg bg-[var(--clinical-critical)] text-white text-xs font-semibold"
        >
          {isAr ? 'تسجيل وفرز فوري (ESI + NEWS2 + qSOFA)' : 'Intake & Run Deterministic Triage'}
        </button>
      </form>

      <div className="space-y-3">
        {boardQuery.data?.map((v) => (
          <div
            key={v.public_id}
            className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 flex flex-wrap items-center justify-between gap-4"
          >
            <div className="flex items-center gap-3">
              <span className={`px-3 py-1.5 rounded-lg text-xs font-bold ${ESI_COLORS[v.esi_level] || 'bg-slate-600 text-white'}`}>
                ESI-{v.esi_level}
              </span>
              <div>
                <div className="font-bold text-sm">{v.patient_name_ar}</div>
                <div className="text-xs text-[var(--text-secondary)]">
                  <Bdi>{v.patient_mrn}</Bdi> · <Bdi>{v.encounter_number}</Bdi> · NEWS2:{' '}
                  <Bdi className="font-bold">{v.news2_score}</Bdi> ({v.news2_risk_band}) · qSOFA: <Bdi>{v.qsofa_score}</Bdi>
                </div>
              </div>
            </div>
            <div className="flex flex-wrap gap-1.5">
              {v.sepsis_alert && (
                <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-red-600/15 text-[var(--clinical-critical)]">
                  <AlertOctagon className="h-3.5 w-3.5" /> SEPSIS ALERT
                </span>
              )}
              {v.stroke_alert && (
                <span className="px-2.5 py-1 rounded-full text-xs font-bold bg-red-600/15 text-[var(--clinical-critical)]">
                  CODE STROKE
                </span>
              )}
              {v.acs_alert && (
                <span className="px-2.5 py-1 rounded-full text-xs font-bold bg-orange-600/15 text-[var(--clinical-high)]">
                  ACS PROTOCOL
                </span>
              )}
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
