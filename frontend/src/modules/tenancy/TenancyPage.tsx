import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Building2, Plus } from 'lucide-react';
import { apiClient, type HospitalDto } from '../../shared/api/client';
import { useAuth } from '../../app/AuthProvider';
import { Bdi } from '../../shared/components/Bdi';

export function TenancyPage() {
  const { t, i18n } = useTranslation();
  const { hasPermission } = useAuth();
  const queryClient = useQueryClient();

  const [code, setCode] = useState('');
  const [nameAr, setNameAr] = useState('');
  const [nameEn, setNameEn] = useState('');
  const [currency, setCurrency] = useState('EGP');

  const hospitalsQuery = useQuery({
    queryKey: ['hospitals'],
    queryFn: async () => (await apiClient.get<{ data: HospitalDto[] }>('/hospitals')).data.data,
  });

  const createHospital = useMutation({
    mutationFn: async () => {
      await apiClient.post('/hospitals', {
        code,
        name_ar: nameAr,
        name_en: nameEn,
        currency_code: currency,
      });
    },
    onSuccess: () => {
      setCode('');
      setNameAr('');
      setNameEn('');
      void queryClient.invalidateQueries({ queryKey: ['hospitals'] });
    },
  });

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    createHospital.mutate();
  };

  return (
    <div className="space-y-6">
      <h1 className="text-xl font-bold">{t('tenancy.title')}</h1>

      {hasPermission('tenancy.hospital.create') && (
        <form
          onSubmit={onSubmit}
          className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-4"
        >
          <div className="text-sm font-semibold flex items-center gap-2">
            <Plus className="h-4 w-4 text-[var(--brand-primary)]" />
            <span>{t('tenancy.addHospital')}</span>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input
              required
              dir="ltr"
              placeholder={t('tenancy.code')}
              value={code}
              onChange={(e) => setCode(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            />
            <input
              required
              placeholder={t('tenancy.nameAr')}
              value={nameAr}
              onChange={(e) => setNameAr(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            />
            <input
              required
              dir="ltr"
              placeholder={t('tenancy.nameEn')}
              value={nameEn}
              onChange={(e) => setNameEn(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            />
            <div className="flex gap-2">
              <select
                value={currency}
                onChange={(e) => setCurrency(e.target.value)}
                className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
              >
                <option value="EGP">EGP</option>
                <option value="SAR">SAR</option>
                <option value="AED">AED</option>
                <option value="USD">USD</option>
              </select>
              <button
                type="submit"
                disabled={createHospital.isPending}
                className="flex-1 px-4 py-2 rounded-lg bg-[var(--brand-primary)] text-white text-sm font-semibold"
              >
                {t('actions.create')}
              </button>
            </div>
          </div>
        </form>
      )}

      <div className="space-y-4">
        {hospitalsQuery.isLoading && <div className="text-sm text-[var(--text-secondary)]">{t('states.loading')}</div>}
        {hospitalsQuery.data?.map((hospital) => (
          <div
            key={hospital.public_id}
            className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-3"
          >
            <div className="flex items-center justify-between gap-4">
              <div className="flex items-center gap-2.5">
                <Building2 className="h-5 w-5 text-[var(--brand-primary)]" />
                <div>
                  <div className="font-bold text-sm">
                    {i18n.language === 'ar' ? hospital.name_ar : hospital.name_en}
                  </div>
                  <div className="text-xs text-[var(--text-secondary)]">
                    <Bdi>{hospital.code}</Bdi> · <Bdi>{hospital.currency_code}</Bdi>
                  </div>
                </div>
              </div>
              <span className="text-xs text-[var(--text-secondary)]">
                <Bdi>{hospital.public_id.slice(0, 13)}…</Bdi>
              </span>
            </div>

            {hospital.branches && hospital.branches.length > 0 && (
              <div className="ps-6 border-s-2 border-[var(--border-default)] space-y-2">
                {hospital.branches.map((branch) => (
                  <div key={branch.public_id} className="rounded-lg bg-[var(--bg-subtle)] p-3 text-xs space-y-1.5">
                    <div className="flex items-center justify-between font-semibold">
                      <span>{i18n.language === 'ar' ? branch.name_ar : branch.name_en}</span>
                      <Bdi>{branch.timezone}</Bdi>
                    </div>
                    {branch.departments && branch.departments.length > 0 && (
                      <div className="flex flex-wrap gap-1.5">
                        {branch.departments.map((dept) => (
                          <span
                            key={dept.public_id}
                            className="px-2 py-0.5 rounded bg-[var(--bg-surface)] border border-[var(--border-default)]"
                          >
                            {i18n.language === 'ar' ? dept.name_ar : dept.name_en} (<Bdi>{dept.code}</Bdi>)
                          </span>
                        ))}
                      </div>
                    )}
                  </div>
                ))}
              </div>
            )}
          </div>
        ))}
      </div>
    </div>
  );
}
