import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, BellRing, ClipboardList, Search, UserPlus } from 'lucide-react';
import { apiClient } from '../../shared/api/client';
import { Bdi } from '../../shared/components/Bdi';

interface PatientSummary {
  public_id: string;
  mrn: string;
  full_name_ar: string;
  full_name_en?: string | null;
  phone_primary?: string | null;
  blood_group: string;
  gender: string;
}

interface ClinicItem {
  public_id: string;
  code: string;
  name_ar: string;
  name_en: string;
  specialty: string;
}

interface QueueTicketRow {
  public_id: string;
  ticket_number: string;
  priority: number;
  status: string;
  patient_mrn: string;
  patient_name_ar: string;
  patient_name_en?: string | null;
  clinic_name_ar: string;
  clinic_name_en: string;
}

interface DuplicateCandidate {
  public_id: string;
  mrn: string;
  full_name_ar: string;
  match_reason: string;
  score: number;
}

export function ReceptionPage() {
  const { i18n } = useTranslation();
  const queryClient = useQueryClient();
  const isAr = i18n.language === 'ar';

  const [search, setSearch] = useState('');
  const [fullNameAr, setFullNameAr] = useState('');
  const [fullNameEn, setFullNameEn] = useState('');
  const [nationalId, setNationalId] = useState('');
  const [phone, setPhone] = useState('');
  const [gender, setGender] = useState('male');
  const [bloodGroup, setBloodGroup] = useState('O+');
  const [duplicates, setDuplicates] = useState<DuplicateCandidate[]>([]);
  const [selectedPatientId, setSelectedPatientId] = useState('');
  const [selectedClinicId, setSelectedClinicId] = useState('');
  const [complaint, setComplaint] = useState('');
  const [feedback, setFeedback] = useState<string | null>(null);

  const patientsQuery = useQuery({
    queryKey: ['patients', search],
    queryFn: async () =>
      (await apiClient.get<{ data: PatientSummary[] }>('/patients', { params: search ? { search } : {} })).data.data,
  });

  const clinicsQuery = useQuery({
    queryKey: ['opd-clinics'],
    queryFn: async () => (await apiClient.get<{ data: ClinicItem[] }>('/opd/clinics')).data.data,
  });

  const queueQuery = useQuery({
    queryKey: ['opd-queue'],
    queryFn: async () => (await apiClient.get<{ data: QueueTicketRow[] }>('/opd/queue')).data.data,
  });

  const checkDuplicates = async () => {
    const res = await apiClient.post<{ data: { candidates: DuplicateCandidate[] } }>('/patients/duplicate-check', {
      national_id: nationalId || undefined,
      full_name_ar: fullNameAr || undefined,
      phone_primary: phone || undefined,
    });
    setDuplicates(res.data.data.candidates);
  };

  const registerPatient = useMutation({
    mutationFn: async () =>
      (
        await apiClient.post<{ data: PatientSummary }>('/patients', {
          full_name_ar: fullNameAr,
          full_name_en: fullNameEn || undefined,
          national_id: nationalId || undefined,
          phone_primary: phone || undefined,
          gender,
          blood_group: bloodGroup,
        })
      ).data.data,
    onSuccess: (patient) => {
      setFullNameAr('');
      setFullNameEn('');
      setNationalId('');
      setPhone('');
      setDuplicates([]);
      setSelectedPatientId(patient.public_id);
      setFeedback(isAr ? `تم تسجيل المريض بنجاح — MRN: ${patient.mrn}` : `Patient registered — MRN: ${patient.mrn}`);
      void queryClient.invalidateQueries({ queryKey: ['patients'] });
    },
  });

  const bookWalkIn = useMutation({
    mutationFn: async () =>
      apiClient.post('/opd/appointments', {
        patient_public_id: selectedPatientId,
        clinic_public_id: selectedClinicId,
        booking_type: 'walk_in',
        auto_check_in: true,
        chief_complaint: complaint || undefined,
      }),
    onSuccess: () => {
      setComplaint('');
      setFeedback(isAr ? 'تم تسجيل الوصول وإصدار تذكرة الانتظار.' : 'Checked in and queue ticket issued.');
      void queryClient.invalidateQueries({ queryKey: ['opd-queue'] });
    },
  });

  const callTicket = useMutation({
    mutationFn: async (ticketPublicId: string) => apiClient.post(`/opd/queue/${ticketPublicId}/call`),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['opd-queue'] }),
  });

  const onRegister = (e: FormEvent) => {
    e.preventDefault();
    registerPatient.mutate();
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <h1 className="text-xl font-bold">{isAr ? 'مكتب الاستقبال وحجز العيادات والطوابير' : 'Reception, Check-In & OPD Queues'}</h1>
        {feedback && (
          <span className="px-3 py-1.5 rounded-lg text-xs font-semibold bg-emerald-500/15 text-[var(--clinical-normal)]">
            {feedback}
          </span>
        )}
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Fast Patient Registration + Duplicate Check */}
        <form
          onSubmit={onRegister}
          className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-4"
        >
          <div className="flex items-center justify-between">
            <div className="flex items-center gap-2 font-semibold text-sm">
              <UserPlus className="h-4 w-4 text-[var(--brand-primary)]" />
              <span>{isAr ? 'تسجيل مريض جديد + كشف التكرار (MPI)' : 'Register Patient + Duplicate Check'}</span>
            </div>
            <button
              type="button"
              onClick={() => void checkDuplicates()}
              className="px-2.5 py-1 rounded-md border border-[var(--border-default)] text-xs hover:bg-[var(--bg-subtle)]"
            >
              {isAr ? 'فحص التكرار' : 'Check Duplicates'}
            </button>
          </div>

          {duplicates.length > 0 && (
            <div className="p-3 rounded-lg bg-amber-500/10 border border-amber-500/30 text-xs space-y-1">
              <div className="font-semibold text-[var(--clinical-high)] flex items-center gap-1.5">
                <AlertTriangle className="h-4 w-4" />
                <span>{isAr ? 'تنبيه: مرضى مشابهون مسجّلون مسبقاً' : 'Warning: Potential Duplicate Patients Found'}</span>
              </div>
              {duplicates.map((d) => (
                <div key={d.public_id} className="flex justify-between">
                  <span>{d.full_name_ar}</span>
                  <Bdi>
                    {d.mrn} ({d.match_reason})
                  </Bdi>
                </div>
              ))}
            </div>
          )}

          <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
            <input
              required
              placeholder={isAr ? 'الاسم الكامل بالعربية' : 'Full Name (Arabic)'}
              value={fullNameAr}
              onChange={(e) => setFullNameAr(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            />
            <input
              dir="ltr"
              placeholder={isAr ? 'الاسم بالإنجليزية (اختياري)' : 'Full Name (English)'}
              value={fullNameEn}
              onChange={(e) => setFullNameEn(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            />
            <input
              dir="ltr"
              placeholder={isAr ? 'الرقم القومي / الجواز' : 'National ID / Passport'}
              value={nationalId}
              onChange={(e) => setNationalId(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            />
            <input
              dir="ltr"
              placeholder={isAr ? 'رقم الهاتف' : 'Primary Phone'}
              value={phone}
              onChange={(e) => setPhone(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            />
            <select
              value={gender}
              onChange={(e) => setGender(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            >
              <option value="male">{isAr ? 'ذكر' : 'Male'}</option>
              <option value="female">{isAr ? 'أنثى' : 'Female'}</option>
            </select>
            <select
              value={bloodGroup}
              onChange={(e) => setBloodGroup(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            >
              {['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'unknown'].map((bg) => (
                <option key={bg} value={bg}>
                  {bg}
                </option>
              ))}
            </select>
          </div>

          <button
            type="submit"
            disabled={registerPatient.isPending}
            className="w-full py-2.5 rounded-lg bg-[var(--brand-primary)] text-white text-sm font-semibold"
          >
            {isAr ? 'تسجيل وإصدار رقم طبي MRN' : 'Register & Generate MRN'}
          </button>
        </form>

        {/* Walk-In Check-In & Ticket Issuance */}
        <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-4">
          <div className="flex items-center gap-2 font-semibold text-sm">
            <ClipboardList className="h-4 w-4 text-[var(--brand-primary)]" />
            <span>{isAr ? 'فتح زيارة وإصدار تذكرة انتظار' : 'Check-In & Issue Queue Ticket'}</span>
          </div>

          <div className="relative">
            <Search className="h-4 w-4 absolute top-2.5 start-3 text-[var(--text-secondary)]" />
            <input
              placeholder={isAr ? 'ابحث بالاسم أو MRN أو الهاتف...' : 'Search patient by name, MRN, or phone...'}
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="w-full ps-9 pe-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            />
          </div>

          <select
            value={selectedPatientId}
            onChange={(e) => setSelectedPatientId(e.target.value)}
            className="w-full px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
          >
            <option value="">{isAr ? '-- اختر المريض --' : '-- Select Patient --'}</option>
            {patientsQuery.data?.map((p) => (
              <option key={p.public_id} value={p.public_id}>
                {p.mrn} — {isAr ? p.full_name_ar : p.full_name_en || p.full_name_ar}
              </option>
            ))}
          </select>

          <select
            value={selectedClinicId}
            onChange={(e) => setSelectedClinicId(e.target.value)}
            className="w-full px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
          >
            <option value="">{isAr ? '-- اختر العيادة --' : '-- Select Clinic --'}</option>
            {clinicsQuery.data?.map((c) => (
              <option key={c.public_id} value={c.public_id}>
                {c.code} — {isAr ? c.name_ar : c.name_en}
              </option>
            ))}
          </select>

          <input
            placeholder={isAr ? 'الشكوى الرئيسية (اختياري)' : 'Chief Complaint (Optional)'}
            value={complaint}
            onChange={(e) => setComplaint(e.target.value)}
            className="w-full px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
          />

          <button
            type="button"
            disabled={!selectedPatientId || !selectedClinicId || bookWalkIn.isPending}
            onClick={() => bookWalkIn.mutate()}
            className="w-full py-2.5 rounded-lg bg-[var(--brand-primary)] text-white text-sm font-semibold disabled:opacity-50"
          >
            {isAr ? 'تسجيل الوصول وإصدار التذكرة' : 'Check-In & Issue Ticket'}
          </button>
        </div>
      </div>

      {/* Live Queue Board */}
      <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-3">
        <div className="flex items-center gap-2 font-semibold text-sm">
          <BellRing className="h-4 w-4 text-[var(--brand-primary)]" />
          <span>{isAr ? 'لوحة طابور الانتظار اللحظية' : 'Live OPD Waiting Queue'}</span>
        </div>

        <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
          {queueQuery.data?.length === 0 && (
            <div className="text-xs text-[var(--text-secondary)]">
              {isAr ? 'لا توجد تذاكر انتظار حالياً.' : 'No active waiting tickets.'}
            </div>
          )}
          {queueQuery.data?.map((ticket) => (
            <div
              key={ticket.public_id}
              className="rounded-lg border border-[var(--border-default)] bg-[var(--bg-subtle)] p-4 flex items-center justify-between gap-3"
            >
              <div>
                <div className="font-bold text-base text-[var(--brand-primary)]">
                  <Bdi>{ticket.ticket_number}</Bdi>
                </div>
                <div className="text-sm font-semibold">
                  {isAr ? ticket.patient_name_ar : ticket.patient_name_en || ticket.patient_name_ar}
                </div>
                <div className="text-xs text-[var(--text-secondary)]">
                  <Bdi>{ticket.patient_mrn}</Bdi> · {isAr ? ticket.clinic_name_ar : ticket.clinic_name_en}
                </div>
              </div>
              {ticket.status === 'waiting' ? (
                <button
                  type="button"
                  onClick={() => callTicket.mutate(ticket.public_id)}
                  className="px-3 py-1.5 rounded-lg bg-[var(--brand-primary)] text-white text-xs font-semibold"
                >
                  {isAr ? 'استدعاء' : 'Call'}
                </button>
              ) : (
                <span className="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-500/15 text-[var(--clinical-normal)]">
                  {ticket.status}
                </span>
              )}
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
