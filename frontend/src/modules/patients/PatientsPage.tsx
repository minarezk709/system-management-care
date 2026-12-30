import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { AlertOctagon, FileText, QrCode, ShieldAlert } from 'lucide-react';
import { apiClient } from '../../shared/api/client';
import { Bdi } from '../../shared/components/Bdi';

interface AllergyDto {
  public_id: string;
  allergen_type: string;
  substance: string;
  reaction?: string | null;
  severity: string;
}

interface PatientListDto {
  public_id: string;
  mrn: string;
  full_name_ar: string;
  full_name_en?: string | null;
  gender: string;
  blood_group: string;
  qr_token: string;
  allergies?: AllergyDto[];
}

interface Patient360Response {
  patient: PatientListDto;
  encounters: Array<{ public_id: string; encounter_number: string; encounter_type: string; status: string; started_at: string }>;
  diagnoses: Array<{ public_id: string; icd10_code: string; description_en: string; description_ar?: string | null }>;
  clinical_notes: Array<{ public_id: string; note_type: string; status: string; assessment?: string | null; plan?: string | null }>;
  orders: Array<{ public_id: string; order_number: string; order_category: string; priority: string; status: string }>;
}

export function PatientsPage() {
  const { i18n } = useTranslation();
  const queryClient = useQueryClient();
  const isAr = i18n.language === 'ar';

  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [substance, setSubstance] = useState('');
  const [reaction, setReaction] = useState('');
  const [severity, setSeverity] = useState('severe');

  const listQuery = useQuery({
    queryKey: ['patients'],
    queryFn: async () => (await apiClient.get<{ data: PatientListDto[] }>('/patients')).data.data,
  });

  const activePatientId = selectedId ?? listQuery.data?.[0]?.public_id ?? null;

  const profileQuery = useQuery({
    queryKey: ['patient-360', activePatientId],
    enabled: Boolean(activePatientId),
    queryFn: async () => (await apiClient.get<{ data: Patient360Response }>(`/patients/${activePatientId}`)).data.data,
  });

  const addAllergy = useMutation({
    mutationFn: async () =>
      apiClient.post(`/patients/${activePatientId}/allergies`, {
        allergen_type: 'drug',
        substance,
        reaction,
        severity,
      }),
    onSuccess: () => {
      setSubstance('');
      setReaction('');
      void queryClient.invalidateQueries({ queryKey: ['patient-360', activePatientId] });
      void queryClient.invalidateQueries({ queryKey: ['patients'] });
    },
  });

  const onAllergySubmit = (e: FormEvent) => {
    e.preventDefault();
    if (activePatientId) {
      addAllergy.mutate();
    }
  };

  const profile = profileQuery.data;

  return (
    <div className="grid grid-cols-1 lg:grid-cols-4 gap-6">
      {/* Patient Directory Column */}
      <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 space-y-2">
        <div className="font-bold text-sm">{isAr ? 'سجل المرضى الموحد (MPI)' : 'Master Patient Index'}</div>
        {listQuery.data?.map((p) => (
          <button
            key={p.public_id}
            type="button"
            onClick={() => setSelectedId(p.public_id)}
            className={`w-full text-start p-3 rounded-lg border text-xs transition-colors ${
              activePatientId === p.public_id
                ? 'border-[var(--brand-primary)] bg-[var(--brand-primary)]/10'
                : 'border-[var(--border-default)] hover:bg-[var(--bg-subtle)]'
            }`}
          >
            <div className="font-bold text-sm">{isAr ? p.full_name_ar : p.full_name_en || p.full_name_ar}</div>
            <div className="text-[var(--text-secondary)] mt-0.5">
              <Bdi>{p.mrn}</Bdi> · <Bdi>{p.blood_group}</Bdi>
            </div>
          </button>
        ))}
      </div>

      {/* Unified 360° Patient EMR */}
      <div className="lg:col-span-3 space-y-5">
        {profile && (
          <>
            {/* Sticky Patient Identity & Allergy Safety Banner */}
            <div className="rounded-xl border-2 border-[var(--brand-primary)]/40 bg-[var(--bg-surface)] p-5 space-y-3">
              <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                  <h1 className="text-xl font-bold">
                    {isAr ? profile.patient.full_name_ar : profile.patient.full_name_en || profile.patient.full_name_ar}
                  </h1>
                  <div className="text-xs text-[var(--text-secondary)] mt-1 flex flex-wrap gap-3">
                    <span>
                      MRN: <Bdi className="font-semibold text-[var(--text-primary)]">{profile.patient.mrn}</Bdi>
                    </span>
                    <span>
                      {isAr ? 'فصيلة الدم' : 'Blood'}: <Bdi className="font-semibold">{profile.patient.blood_group}</Bdi>
                    </span>
                    <span className="inline-flex items-center gap-1">
                      <QrCode className="h-3.5 w-3.5" />
                      <Bdi>{profile.patient.qr_token}</Bdi>
                    </span>
                  </div>
                </div>
              </div>

              {/* Critical Red Allergy Badges */}
              <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-[var(--border-default)]">
                <span className="text-xs font-bold text-[var(--clinical-critical)] inline-flex items-center gap-1">
                  <AlertOctagon className="h-4 w-4" />
                  {isAr ? 'الحساسية النشطة:' : 'Active Allergies:'}
                </span>
                {profile.patient.allergies && profile.patient.allergies.length > 0 ? (
                  profile.patient.allergies.map((a) => (
                    <span
                      key={a.public_id}
                      className="px-2.5 py-1 rounded-full text-xs font-bold bg-red-500/15 text-[var(--clinical-critical)] border border-red-500/30"
                    >
                      <Bdi>{a.substance}</Bdi> ({a.severity})
                    </span>
                  ))
                ) : (
                  <span className="text-xs text-[var(--text-secondary)]">
                    {isAr ? 'لا توجد حساسية مسجّلة' : 'No known allergies recorded'}
                  </span>
                )}
              </div>
            </div>

            {/* Add Allergy Inline Form */}
            <form
              onSubmit={onAllergySubmit}
              className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 flex flex-wrap gap-2 items-center"
            >
              <ShieldAlert className="h-4 w-4 text-[var(--clinical-critical)]" />
              <input
                required
                placeholder={isAr ? 'المادة المسببة للحساسية (مثل Aspirin)' : 'Allergen substance'}
                value={substance}
                onChange={(e) => setSubstance(e.target.value)}
                className="flex-1 min-w-[160px] px-3 py-1.5 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-xs"
              />
              <input
                placeholder={isAr ? 'رد الفعل' : 'Reaction'}
                value={reaction}
                onChange={(e) => setReaction(e.target.value)}
                className="flex-1 min-w-[160px] px-3 py-1.5 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-xs"
              />
              <select
                value={severity}
                onChange={(e) => setSeverity(e.target.value)}
                className="px-2.5 py-1.5 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-xs"
              >
                <option value="mild">Mild</option>
                <option value="moderate">Moderate</option>
                <option value="severe">Severe</option>
                <option value="anaphylaxis">Anaphylaxis</option>
              </select>
              <button
                type="submit"
                className="px-3 py-1.5 rounded-lg bg-[var(--clinical-critical)] text-white text-xs font-semibold"
              >
                {isAr ? 'تسجيل حساسية' : 'Record Allergy'}
              </button>
            </form>

            {/* Encounters, Diagnoses, Notes & Orders Summary */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 space-y-2">
                <div className="font-semibold text-sm flex items-center gap-1.5">
                  <FileText className="h-4 w-4 text-[var(--brand-primary)]" />
                  <span>{isAr ? 'الزيارات والتشخيصات (ICD-10)' : 'Encounters & ICD-10 Diagnoses'}</span>
                </div>
                {profile.encounters.length === 0 ? (
                  <p className="text-xs text-[var(--text-secondary)]">{isAr ? 'لا توجد زيارات بعد.' : 'No encounters yet.'}</p>
                ) : (
                  profile.encounters.map((enc) => (
                    <div key={enc.public_id} className="p-2.5 rounded-lg bg-[var(--bg-subtle)] text-xs flex justify-between">
                      <Bdi className="font-semibold">{enc.encounter_number}</Bdi>
                      <span>{enc.status}</span>
                    </div>
                  ))
                )}
                {profile.diagnoses.map((d) => (
                  <div key={d.public_id} className="p-2 rounded border border-[var(--border-default)] text-xs">
                    <Bdi className="font-bold text-[var(--brand-primary)]">{d.icd10_code}</Bdi> — {d.description_en}
                  </div>
                ))}
              </div>

              <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 space-y-2">
                <div className="font-semibold text-sm">{isAr ? 'الطلبات الطبية (CPOE)' : 'Clinical Orders (CPOE)'}</div>
                {profile.orders.length === 0 ? (
                  <p className="text-xs text-[var(--text-secondary)]">{isAr ? 'لا توجد طلبات مسجّلة.' : 'No orders recorded.'}</p>
                ) : (
                  profile.orders.map((ord) => (
                    <div key={ord.public_id} className="p-2.5 rounded-lg bg-[var(--bg-subtle)] text-xs flex justify-between">
                      <Bdi className="font-semibold">{ord.order_number}</Bdi>
                      <span>
                        {ord.order_category} · {ord.priority}
                      </span>
                    </div>
                  ))
                )}
              </div>
            </div>
          </>
        )}
      </div>
    </div>
  );
}
