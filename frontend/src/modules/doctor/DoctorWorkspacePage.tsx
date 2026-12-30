import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { CheckCircle2, FileSignature, Stethoscope } from 'lucide-react';
import { apiClient, type DepartmentDto } from '../../shared/api/client';
import { Bdi } from '../../shared/components/Bdi';

interface EncounterListRow {
  public_id: string;
  encounter_number: string;
  encounter_type: string;
  status: string;
  patient_mrn: string;
  patient_name_ar: string;
  patient_name_en?: string | null;
}

interface PatientOption {
  public_id: string;
  mrn: string;
  full_name_ar: string;
}

interface EncounterDetailResponse {
  encounter: {
    public_id: string;
    encounter_number: string;
    status: string;
    notes: Array<{
      public_id: string;
      status: string;
      subjective?: string | null;
      assessment?: string | null;
      plan?: string | null;
      amendments?: Array<{ public_id: string; amendment_version: number; amendment_reason: string; addendum_text: string }>;
    }>;
    diagnoses: Array<{ public_id: string; icd10_code: string; description_en: string }>;
  };
  patient: { mrn: string; full_name_ar: string; blood_group: string };
}

export function DoctorWorkspacePage() {
  const { i18n } = useTranslation();
  const queryClient = useQueryClient();
  const isAr = i18n.language === 'ar';

  const [selectedEncId, setSelectedEncId] = useState<string | null>(null);
  const [newPatientId, setNewPatientId] = useState('');
  const [newDeptId, setNewDeptId] = useState('');
  const [subjective, setSubjective] = useState('');
  const [assessment, setAssessment] = useState('');
  const [plan, setPlan] = useState('');
  const [icd10, setIcd10] = useState('I10');
  const [icdDesc, setIcdDesc] = useState('Essential (primary) hypertension');
  const [orderItem, setOrderItem] = useState('Complete Blood Count (CBC)');

  const encountersQuery = useQuery({
    queryKey: ['emr-encounters'],
    queryFn: async () => (await apiClient.get<{ data: EncounterListRow[] }>('/emr/encounters')).data.data,
  });

  const patientsQuery = useQuery({
    queryKey: ['patients'],
    queryFn: async () => (await apiClient.get<{ data: PatientOption[] }>('/patients')).data.data,
  });

  const deptsQuery = useQuery({
    queryKey: ['departments'],
    queryFn: async () => (await apiClient.get<{ data: DepartmentDto[] }>('/departments')).data.data,
  });

  const activeEncId = selectedEncId ?? encountersQuery.data?.[0]?.public_id ?? null;

  const detailQuery = useQuery({
    queryKey: ['emr-encounter', activeEncId],
    enabled: Boolean(activeEncId),
    queryFn: async () =>
      (await apiClient.get<{ data: EncounterDetailResponse }>(`/emr/encounters/${activeEncId}`)).data.data,
  });

  const openEncounter = useMutation({
    mutationFn: async () =>
      (
        await apiClient.post<{ data: { public_id: string } }>('/emr/encounters', {
          patient_public_id: newPatientId,
          department_public_id: newDeptId,
          encounter_type: 'opd',
        })
      ).data.data,
    onSuccess: (enc) => {
      setSelectedEncId(enc.public_id);
      void queryClient.invalidateQueries({ queryKey: ['emr-encounters'] });
    },
  });

  const createSoap = useMutation({
    mutationFn: async () =>
      apiClient.post(`/emr/encounters/${activeEncId}/notes`, {
        note_type: 'soap',
        subjective,
        assessment,
        plan,
      }),
    onSuccess: () => {
      setSubjective('');
      setAssessment('');
      setPlan('');
      void queryClient.invalidateQueries({ queryKey: ['emr-encounter', activeEncId] });
    },
  });

  const signNote = useMutation({
    mutationFn: async (notePublicId: string) => apiClient.post(`/emr/notes/${notePublicId}/sign`),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['emr-encounter', activeEncId] }),
  });

  const addDiagnosis = useMutation({
    mutationFn: async () =>
      apiClient.post(`/emr/encounters/${activeEncId}/diagnoses`, {
        icd10_code: icd10,
        description_en: icdDesc,
      }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['emr-encounter', activeEncId] }),
  });

  const placeOrder = useMutation({
    mutationFn: async () =>
      apiClient.post(`/emr/encounters/${activeEncId}/orders`, {
        order_category: 'lab',
        priority: 'routine',
        items: [{ item_code: 'LAB-CBC', item_name_en: orderItem, quantity: 1 }],
      }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['emr-encounter', activeEncId] }),
  });

  const closeVisit = useMutation({
    mutationFn: async () => apiClient.post(`/emr/encounters/${activeEncId}/close`),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['emr-encounters'] });
      void queryClient.invalidateQueries({ queryKey: ['emr-encounter', activeEncId] });
    },
  });

  const onSaveSoap = (e: FormEvent) => {
    e.preventDefault();
    if (activeEncId) {
      createSoap.mutate();
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-xl font-bold flex items-center gap-2">
          <Stethoscope className="h-5 w-5 text-[var(--brand-primary)]" />
          <span>{isAr ? 'مساحة عمل الطبيب (EMR & CPOE)' : 'Doctor Consultation Cockpit'}</span>
        </h1>

        <div className="flex flex-wrap gap-2">
          <select
            value={newPatientId}
            onChange={(e) => setNewPatientId(e.target.value)}
            className="px-2.5 py-1.5 rounded-lg border border-[var(--border-default)] bg-[var(--bg-surface)] text-xs"
          >
            <option value="">{isAr ? '-- مريض --' : '-- Patient --'}</option>
            {patientsQuery.data?.map((p) => (
              <option key={p.public_id} value={p.public_id}>
                {p.mrn} — {p.full_name_ar}
              </option>
            ))}
          </select>
          <select
            value={newDeptId}
            onChange={(e) => setNewDeptId(e.target.value)}
            className="px-2.5 py-1.5 rounded-lg border border-[var(--border-default)] bg-[var(--bg-surface)] text-xs"
          >
            <option value="">{isAr ? '-- القسم --' : '-- Department --'}</option>
            {deptsQuery.data?.map((d) => (
              <option key={d.public_id} value={d.public_id}>
                {isAr ? d.name_ar : d.name_en}
              </option>
            ))}
          </select>
          <button
            type="button"
            disabled={!newPatientId || !newDeptId}
            onClick={() => openEncounter.mutate()}
            className="px-3 py-1.5 rounded-lg bg-[var(--brand-primary)] text-white text-xs font-semibold disabled:opacity-50"
          >
            {isAr ? 'فتح كشف جديد' : 'Open Encounter'}
          </button>
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-4 gap-6">
        <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 space-y-2">
          <div className="text-xs font-bold text-[var(--text-secondary)]">
            {isAr ? 'الزيارات المفتوحة والسابقة' : 'Encounters'}
          </div>
          {encountersQuery.data?.map((e) => (
            <button
              key={e.public_id}
              type="button"
              onClick={() => setSelectedEncId(e.public_id)}
              className={`w-full text-start p-3 rounded-lg border text-xs ${
                activeEncId === e.public_id
                  ? 'border-[var(--brand-primary)] bg-[var(--brand-primary)]/10'
                  : 'border-[var(--border-default)]'
              }`}
            >
              <div className="font-bold">
                <Bdi>{e.encounter_number}</Bdi>
              </div>
              <div>{isAr ? e.patient_name_ar : e.patient_name_en || e.patient_name_ar}</div>
              <div className="text-[var(--text-secondary)]">{e.status}</div>
            </button>
          ))}
        </div>

        <div className="lg:col-span-3 space-y-5">
          {detailQuery.data && (
            <>
              <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 flex flex-wrap items-center justify-between gap-4">
                <div>
                  <div className="font-bold text-base">{detailQuery.data.patient.full_name_ar}</div>
                  <div className="text-xs text-[var(--text-secondary)]">
                    <Bdi>{detailQuery.data.encounter.encounter_number}</Bdi> · MRN:{' '}
                    <Bdi>{detailQuery.data.patient.mrn}</Bdi> · {detailQuery.data.encounter.status}
                  </div>
                </div>
                {detailQuery.data.encounter.status !== 'closed' && (
                  <button
                    type="button"
                    onClick={() => closeVisit.mutate()}
                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-700 text-white text-xs font-semibold"
                  >
                    <CheckCircle2 className="h-4 w-4" />
                    <span>{isAr ? 'إغلاق الزيارة' : 'Close Visit'}</span>
                  </button>
                )}
              </div>

              {/* SOAP Clinical Note Form */}
              <form
                onSubmit={onSaveSoap}
                className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-3"
              >
                <div className="font-semibold text-sm">{isAr ? 'ملاحظة طبية (SOAP Note)' : 'SOAP Clinical Note'}</div>
                <textarea
                  rows={2}
                  placeholder={isAr ? 'الشكوى والتاريخ المرضي (Subjective)' : 'Subjective'}
                  value={subjective}
                  onChange={(e) => setSubjective(e.target.value)}
                  className="w-full p-2.5 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
                />
                <textarea
                  rows={2}
                  placeholder={isAr ? 'التقييم السريري (Assessment)' : 'Assessment'}
                  value={assessment}
                  onChange={(e) => setAssessment(e.target.value)}
                  className="w-full p-2.5 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
                />
                <textarea
                  rows={2}
                  placeholder={isAr ? 'خطة العلاج (Plan)' : 'Plan'}
                  value={plan}
                  onChange={(e) => setPlan(e.target.value)}
                  className="w-full p-2.5 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
                />
                <button
                  type="submit"
                  className="px-4 py-2 rounded-lg bg-[var(--brand-primary)] text-white text-xs font-semibold"
                >
                  {isAr ? 'حفظ مسودة SOAP' : 'Save Draft Note'}
                </button>
              </form>

              {/* Existing Notes with Digital Sign-off */}
              <div className="space-y-2">
                {detailQuery.data.encounter.notes.map((n) => (
                  <div
                    key={n.public_id}
                    className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 flex items-start justify-between gap-4 text-xs"
                  >
                    <div className="space-y-1">
                      <div className="font-bold">
                        SOAP ({n.status.toUpperCase()})
                      </div>
                      <div>{n.assessment || n.subjective}</div>
                      {n.plan && <div className="text-[var(--text-secondary)]">Plan: {n.plan}</div>}
                    </div>
                    {n.status === 'draft' && (
                      <button
                        type="button"
                        onClick={() => signNote.mutate(n.public_id)}
                        className="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-[var(--brand-primary)] text-white font-semibold shrink-0"
                      >
                        <FileSignature className="h-3.5 w-3.5" />
                        <span>{isAr ? 'توقيع واعتماد' : 'Sign & Lock'}</span>
                      </button>
                    )}
                  </div>
                ))}
              </div>

              {/* Quick ICD-10 & CPOE Order Panel */}
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 space-y-2">
                  <div className="font-semibold text-xs">{isAr ? 'إضافة تشخيص ICD-10' : 'Add ICD-10 Diagnosis'}</div>
                  <div className="flex gap-2">
                    <input
                      dir="ltr"
                      value={icd10}
                      onChange={(e) => setIcd10(e.target.value)}
                      className="w-24 px-2 py-1.5 rounded border border-[var(--border-default)] bg-[var(--bg-canvas)] text-xs"
                    />
                    <input
                      value={icdDesc}
                      onChange={(e) => setIcdDesc(e.target.value)}
                      className="flex-1 px-2 py-1.5 rounded border border-[var(--border-default)] bg-[var(--bg-canvas)] text-xs"
                    />
                    <button
                      type="button"
                      onClick={() => addDiagnosis.mutate()}
                      className="px-3 py-1.5 rounded bg-[var(--brand-primary)] text-white text-xs font-semibold"
                    >
                      +
                    </button>
                  </div>
                </div>

                <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 space-y-2">
                  <div className="font-semibold text-xs">{isAr ? 'طلب تحاليل / أشعة (CPOE)' : 'Place CPOE Lab Order'}</div>
                  <div className="flex gap-2">
                    <input
                      value={orderItem}
                      onChange={(e) => setOrderItem(e.target.value)}
                      className="flex-1 px-2 py-1.5 rounded border border-[var(--border-default)] bg-[var(--bg-canvas)] text-xs"
                    />
                    <button
                      type="button"
                      onClick={() => placeOrder.mutate()}
                      className="px-3 py-1.5 rounded bg-[var(--brand-primary)] text-white text-xs font-semibold"
                    >
                      {isAr ? 'إرسال الطلب' : 'Order'}
                    </button>
                  </div>
                </div>
              </div>
            </>
          )}
        </div>
      </div>
    </div>
  );
}
