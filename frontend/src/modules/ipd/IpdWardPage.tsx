import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { BedDouble, Pill } from 'lucide-react';
import { apiClient } from '../../shared/api/client';
import { Bdi } from '../../shared/components/Bdi';

interface BedItem {
  public_id: string;
  bed_code: string;
  bed_type: string;
  status: string;
}

interface WardItem {
  public_id: string;
  code: string;
  name_ar: string;
  name_en: string;
  ward_type: string;
  beds: BedItem[];
}

interface MarItem {
  public_id: string;
  drug_name: string;
  dose: string;
  route: string;
  status: string;
  scheduled_at: string;
}

const BED_STYLES: Record<string, string> = {
  available: 'border-emerald-500/40 bg-emerald-500/10 text-[var(--clinical-normal)]',
  occupied: 'border-red-500/40 bg-red-500/10 text-[var(--clinical-critical)]',
  dirty: 'border-amber-500/40 bg-amber-500/10 text-[var(--clinical-high)]',
  cleaning: 'border-sky-500/40 bg-sky-500/10 text-[var(--clinical-info)]',
  reserved: 'border-indigo-500/40 bg-indigo-500/10 text-indigo-600',
  maintenance: 'border-slate-500/40 bg-slate-500/10 text-[var(--text-secondary)]',
};

export function IpdWardPage() {
  const { i18n } = useTranslation();
  const queryClient = useQueryClient();
  const isAr = i18n.language === 'ar';

  const wardsQuery = useQuery({
    queryKey: ['ipd-wards'],
    queryFn: async () => (await apiClient.get<{ data: WardItem[] }>('/ipd/wards')).data.data,
  });

  const marQuery = useQuery({
    queryKey: ['nursing-mar'],
    queryFn: async () => (await apiClient.get<{ data: MarItem[] }>('/nursing/mar')).data.data,
  });

  const transitionBed = useMutation({
    mutationFn: async ({ bedPublicId, status }: { bedPublicId: string; status: string }) =>
      apiClient.patch(`/ipd/beds/${bedPublicId}/status`, { status }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['ipd-wards'] }),
  });

  return (
    <div className="space-y-6">
      <h1 className="text-xl font-bold flex items-center gap-2">
        <BedDouble className="h-5 w-5 text-[var(--brand-primary)]" />
        <span>{isAr ? 'خريطة الأجنحة والأسرة ومحطة التمريض (IPD & 5-Rights MAR)' : 'IPD Ward Bed Map & Nursing Station'}</span>
      </h1>

      <div className="space-y-5">
        {wardsQuery.data?.map((ward) => (
          <div key={ward.public_id} className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-4">
            <div className="flex items-center justify-between">
              <div className="font-bold text-sm">{isAr ? ward.name_ar : ward.name_en}</div>
              <span className="text-xs px-2 py-0.5 rounded bg-[var(--bg-subtle)]">
                <Bdi>{ward.code}</Bdi> · {ward.ward_type.toUpperCase()}
              </span>
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-5 gap-3">
              {ward.beds.map((bed) => (
                <div key={bed.public_id} className={`rounded-xl border p-3.5 space-y-2 ${BED_STYLES[bed.status] || ''}`}>
                  <div className="font-bold text-sm">
                    <Bdi>{bed.bed_code}</Bdi>
                  </div>
                  <div className="text-xs font-semibold uppercase">{bed.status}</div>
                  {bed.status === 'dirty' && (
                    <button
                      type="button"
                      onClick={() => transitionBed.mutate({ bedPublicId: bed.public_id, status: 'cleaning' })}
                      className="w-full py-1 rounded bg-[var(--bg-surface)] text-[var(--text-primary)] text-[11px] font-semibold border border-[var(--border-default)]"
                    >
                      {isAr ? 'بدء التنظيف' : 'Start Clean'}
                    </button>
                  )}
                  {bed.status === 'cleaning' && (
                    <button
                      type="button"
                      onClick={() => transitionBed.mutate({ bedPublicId: bed.public_id, status: 'available' })}
                      className="w-full py-1 rounded bg-emerald-700 text-white text-[11px] font-semibold"
                    >
                      {isAr ? 'جاهز للاستقبال' : 'Mark Ready'}
                    </button>
                  )}
                </div>
              ))}
            </div>
          </div>
        ))}
      </div>

      {/* Nursing MAR Summary */}
      <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-3">
        <div className="font-semibold text-sm flex items-center gap-2">
          <Pill className="h-4 w-4 text-[var(--brand-primary)]" />
          <span>{isAr ? 'سجل إعطاء الدواء بالحقوق الخمسة (5-Rights MAR)' : 'Medication Administration Record (MAR)'}</span>
        </div>
        {marQuery.data?.length === 0 ? (
          <div className="text-xs text-[var(--text-secondary)]">
            {isAr ? 'لا توجد جرعات مجدولة حالياً.' : 'No scheduled MAR doses yet.'}
          </div>
        ) : (
          <div className="space-y-2">
            {marQuery.data?.map((m) => (
              <div key={m.public_id} className="p-3 rounded-lg bg-[var(--bg-subtle)] text-xs flex justify-between">
                <span>
                  <Bdi className="font-bold">{m.drug_name}</Bdi> — {m.dose} ({m.route})
                </span>
                <span className="font-semibold uppercase">{m.status}</span>
              </div>
            ))}
          </div>
        )}
      </div>
    </div>
  );
}
