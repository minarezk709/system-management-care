import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { Building2, CheckCircle2, ShieldAlert, ShieldCheck, Users } from 'lucide-react';
import { apiClient, type HospitalDto, type RoleDto, type UserProfileDto } from '../../shared/api/client';
import { useAuth } from '../../app/AuthProvider';
import { Bdi } from '../../shared/components/Bdi';

export function DashboardPage() {
  const { t, i18n } = useTranslation();
  const { user, hasPermission } = useAuth();

  const hospitalsQuery = useQuery({
    queryKey: ['hospitals'],
    enabled: hasPermission('tenancy.hospital.view'),
    queryFn: async () => (await apiClient.get<{ data: HospitalDto[] }>('/hospitals')).data.data,
  });

  const usersQuery = useQuery({
    queryKey: ['users'],
    enabled: hasPermission('identity.user.view'),
    queryFn: async () => (await apiClient.get<{ data: UserProfileDto[] }>('/users')).data.data,
  });

  const rolesQuery = useQuery({
    queryKey: ['roles'],
    enabled: hasPermission('identity.role.view'),
    queryFn: async () => (await apiClient.get<{ data: RoleDto[] }>('/roles')).data.data,
  });

  const auditVerifyQuery = useQuery({
    queryKey: ['audit-verify'],
    enabled: hasPermission('audit.log.view'),
    queryFn: async () =>
      (await apiClient.get<{ data: { valid: boolean; checked_records: number } }>('/audit-logs/verify'))
        .data.data,
  });

  const orgName =
    i18n.language === 'ar' ? user?.organization?.name_ar : user?.organization?.name_en;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-xl font-bold">{t('dashboard.title')}</h1>
        <p className="text-sm text-[var(--text-secondary)] mt-1">
          {t('dashboard.activeOrg')}: <span className="font-semibold text-[var(--text-primary)]">{orgName}</span>{' '}
          (<Bdi>{user?.organization?.code}</Bdi>)
        </p>
      </div>

      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-2">
          <div className="flex items-center justify-between text-xs text-[var(--text-secondary)]">
            <span>{t('dashboard.hospitalsCount')}</span>
            <Building2 className="h-4 w-4 text-[var(--brand-primary)]" />
          </div>
          <div className="text-2xl font-bold tabular-nums">{hospitalsQuery.data?.length ?? '—'}</div>
        </div>

        <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-2">
          <div className="flex items-center justify-between text-xs text-[var(--text-secondary)]">
            <span>{t('dashboard.usersCount')}</span>
            <Users className="h-4 w-4 text-[var(--brand-primary)]" />
          </div>
          <div className="text-2xl font-bold tabular-nums">{usersQuery.data?.length ?? '—'}</div>
        </div>

        <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-2">
          <div className="flex items-center justify-between text-xs text-[var(--text-secondary)]">
            <span>{t('dashboard.rolesCount')}</span>
            <ShieldCheck className="h-4 w-4 text-[var(--brand-primary)]" />
          </div>
          <div className="text-2xl font-bold tabular-nums">{rolesQuery.data?.length ?? '—'}</div>
        </div>

        <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-2">
          <div className="flex items-center justify-between text-xs text-[var(--text-secondary)]">
            <span>{t('dashboard.auditIntegrity')}</span>
            {auditVerifyQuery.data?.valid === false ? (
              <ShieldAlert className="h-4 w-4 text-[var(--clinical-critical)]" />
            ) : (
              <CheckCircle2 className="h-4 w-4 text-[var(--clinical-normal)]" />
            )}
          </div>
          <div className="text-sm font-semibold text-[var(--clinical-normal)]">
            {auditVerifyQuery.data ? `${t('dashboard.verified')} (${auditVerifyQuery.data.checked_records})` : '—'}
          </div>
        </div>
      </div>

      <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 flex items-center justify-between gap-4">
        <div>
          <div className="text-sm font-semibold">{t('dashboard.rlsStatus')}</div>
          <div className="text-xs text-[var(--text-secondary)] mt-0.5">{t('dashboard.rlsActive')}</div>
        </div>
        <span className="px-3 py-1 rounded-full text-xs font-semibold bg-emerald-500/10 text-[var(--clinical-normal)]">
          ACTIVE
        </span>
      </div>
    </div>
  );
}
