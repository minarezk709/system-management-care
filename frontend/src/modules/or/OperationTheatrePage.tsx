import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { CheckCircle2, Scissors } from 'lucide-react';
import { apiClient } from '../../shared/api/client';
import { Bdi } from '../../shared/components/Bdi';

interface TheatreItem {
  public_id: string;
  code: string;
  name_ar: string;
  name_en: string;
  status: string;
}

interface SurgeryRow {
  public_id: string;
  booking_number: string;
  procedure_name_ar: string;
  procedure_name_en: string;
  status: string;
  anesthesia_cleared: boolean;
  surgical_consent_signed: boolean;
  who_sign_in_done: boolean;
  who_time_out_done: boolean;
  who_sign_out_done: boolean;
  theatre_code: string;
  patient_mrn: string;
  patient_name_ar: string;
}

export function OperationTheatrePage() {
  const { i18n } = useTranslation();
  const isAr = i18n.language === 'ar';

  const theatresQuery = useQuery({
    queryKey: ['or-theatres'],
    queryFn: async () => (await apiClient.get<{ data: TheatreItem[] }>('/or/theatres')).data.data,
  });

  const bookingsQuery = useQuery({
    queryKey: ['or-bookings'],
    queryFn: async () => (await apiClient.get<{ data: SurgeryRow[] }>('/or/bookings')).data.data,
  });

  return (
    <div className="space-y-6">
      <h1 className="text-xl font-bold flex items-center gap-2">
        <Scissors className="h-5 w-5 text-[var(--brand-primary)]" />
        <span>{isAr ? 'غرف العمليات وقائمة أمان منظمة الصحة العالمية (WHO Safety Checklist)' : 'Operation Theatre & WHO Surgical Safety Gate'}</span>
      </h1>

      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        {theatresQuery.data?.map((ot) => (
          <div key={ot.public_id} className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 flex items-center justify-between">
            <div>
              <div className="font-bold text-sm">{isAr ? ot.name_ar : ot.name_en}</div>
              <div className="text-xs text-[var(--text-secondary)]">
                <Bdi>{ot.code}</Bdi>
              </div>
            </div>
            <span className="px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-500/15 text-[var(--clinical-normal)] uppercase">
              {ot.status}
            </span>
          </div>
        ))}
      </div>

      <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-3">
        <div className="font-semibold text-sm">{isAr ? 'جدول العمليات المحجوزة وبوابات الأمان' : 'Scheduled Surgeries & Safety Gates'}</div>
        {bookingsQuery.data?.length === 0 ? (
          <div className="text-xs text-[var(--text-secondary)]">
            {isAr ? 'لا توجد عمليات مجدولة حالياً.' : 'No scheduled surgeries yet.'}
          </div>
        ) : (
          bookingsQuery.data?.map((s) => (
            <div key={s.public_id} className="p-4 rounded-lg bg-[var(--bg-subtle)] space-y-2 text-xs">
              <div className="flex justify-between font-bold">
                <span>
                  <Bdi>{s.booking_number}</Bdi> — {isAr ? s.procedure_name_ar : s.procedure_name_en}
                </span>
                <span className="uppercase">{s.status}</span>
              </div>
              <div className="text-[var(--text-secondary)]">
                {s.patient_name_ar} (<Bdi>{s.patient_mrn}</Bdi>) · <Bdi>{s.theatre_code}</Bdi>
              </div>
              <div className="flex flex-wrap gap-2">
                {[
                  ['Anesthesia', s.anesthesia_cleared],
                  ['Consent', s.surgical_consent_signed],
                  ['WHO Sign-In', s.who_sign_in_done],
                  ['WHO Time-Out', s.who_time_out_done],
                  ['WHO Sign-Out', s.who_sign_out_done],
                ].map(([label, ok]) => (
                  <span
                    key={String(label)}
                    className={`inline-flex items-center gap-1 px-2 py-0.5 rounded ${
                      ok ? 'bg-emerald-500/15 text-[var(--clinical-normal)]' : 'bg-[var(--bg-surface)] text-[var(--text-secondary)]'
                    }`}
                  >
                    <CheckCircle2 className="h-3 w-3" /> {String(label)}
                  </span>
                ))}
              </div>
            </div>
          ))
        )}
      </div>
    </div>
  );
}
