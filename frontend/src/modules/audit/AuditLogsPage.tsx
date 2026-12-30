import { useQuery } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { CheckCircle2, ShieldAlert } from 'lucide-react';
import { apiClient, type AuditLogDto } from '../../shared/api/client';
import { Bdi } from '../../shared/components/Bdi';

export function AuditLogsPage() {
  const { t } = useTranslation();

  const logsQuery = useQuery({
    queryKey: ['audit-logs'],
    queryFn: async () => (await apiClient.get<{ data: AuditLogDto[] }>('/audit-logs')).data.data,
  });

  const verifyQuery = useQuery({
    queryKey: ['audit-verify'],
    queryFn: async () =>
      (await apiClient.get<{ data: { valid: boolean; checked_records: number } }>('/audit-logs/verify'))
        .data.data,
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <h1 className="text-xl font-bold">{t('audit.title')}</h1>
        <button
          type="button"
          onClick={() => void verifyQuery.refetch()}
          className="inline-flex items-center gap-2 px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-surface)] text-xs font-semibold"
        >
          {verifyQuery.data?.valid === false ? (
            <ShieldAlert className="h-4 w-4 text-[var(--clinical-critical)]" />
          ) : (
            <CheckCircle2 className="h-4 w-4 text-[var(--clinical-normal)]" />
          )}
          <span>
            {t('actions.verifyChain')} ({verifyQuery.data?.checked_records ?? 0})
          </span>
        </button>
      </div>

      <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] overflow-x-auto">
        <table className="w-full text-xs text-start">
          <thead className="bg-[var(--bg-subtle)] text-[var(--text-secondary)]">
            <tr>
              <th className="p-3 text-start">{t('audit.time')}</th>
              <th className="p-3 text-start">{t('audit.actor')}</th>
              <th className="p-3 text-start">{t('audit.domain')}</th>
              <th className="p-3 text-start">{t('audit.action')}</th>
              <th className="p-3 text-start">{t('audit.resource')}</th>
              <th className="p-3 text-start">{t('audit.hash')}</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[var(--border-default)]">
            {logsQuery.data?.map((row) => (
              <tr key={row.public_id}>
                <td className="p-3">
                  <Bdi>{new Date(row.occurred_at).toISOString().slice(0, 19).replace('T', ' ')}</Bdi>
                </td>
                <td className="p-3">
                  <Bdi>{row.actor_email || 'system'}</Bdi>
                </td>
                <td className="p-3 font-semibold">{row.domain}</td>
                <td className="p-3">
                  <Bdi>{row.action}</Bdi>
                </td>
                <td className="p-3">
                  <Bdi>{row.resource_type}</Bdi>
                </td>
                <td className="p-3 text-[var(--text-secondary)]">
                  <Bdi>{row.row_hash.slice(0, 16)}…</Bdi>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
