import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { ShieldCheck } from 'lucide-react';
import { apiClient, type RoleDto } from '../../shared/api/client';
import { Bdi } from '../../shared/components/Bdi';

export function RolesMatrixPage() {
  const { t, i18n } = useTranslation();

  const rolesQuery = useQuery({
    queryKey: ['roles'],
    queryFn: async () => (await apiClient.get<{ data: RoleDto[] }>('/roles')).data.data,
  });

  return (
    <div className="space-y-6">
      <h1 className="text-xl font-bold">{t('roles.title')}</h1>

      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        {rolesQuery.data?.map((role) => (
          <div
            key={role.public_id}
            className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-4 space-y-3"
          >
            <div className="flex items-start justify-between gap-2">
              <div className="flex items-center gap-2">
                <ShieldCheck className="h-4 w-4 text-[var(--brand-primary)] shrink-0" />
                <div>
                  <div className="font-bold text-sm">
                    {i18n.language === 'ar' ? role.name_ar : role.name_en}
                  </div>
                  <div className="text-xs text-[var(--text-secondary)]">
                    <Bdi>{role.slug}</Bdi> · <Bdi>{role.default_data_scope}</Bdi>
                  </div>
                </div>
              </div>
              <div className="flex gap-1">
                {role.is_read_only && (
                  <span className="px-2 py-0.5 rounded text-[10px] font-semibold bg-amber-500/15 text-[var(--clinical-high)]">
                    {t('roles.readOnly')}
                  </span>
                )}
                <span className="px-2 py-0.5 rounded text-[10px] bg-[var(--bg-subtle)]">
                  {role.is_system ? t('roles.systemRole') : t('roles.customRole')}
                </span>
              </div>
            </div>

            <div className="flex flex-wrap gap-1">
              {role.permissions?.slice(0, 8).map((p) => (
                <span
                  key={p.key}
                  className="px-1.5 py-0.5 rounded text-[10px] bg-[var(--bg-subtle)] text-[var(--text-secondary)]"
                >
                  <Bdi>{p.key}</Bdi>
                </span>
              ))}
              {(role.permissions?.length ?? 0) > 8 && (
                <span className="text-[10px] text-[var(--brand-primary)] font-semibold">
                  +{(role.permissions?.length ?? 0) - 8}
                </span>
              )}
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
