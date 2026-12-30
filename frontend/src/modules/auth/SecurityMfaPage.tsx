import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { ShieldCheck } from 'lucide-react';
import { apiClient } from '../../shared/api/client';
import { useAuth } from '../../app/AuthProvider';
import { Bdi } from '../../shared/components/Bdi';

export function SecurityMfaPage() {
  const { t } = useTranslation();
  const { user, refreshProfile } = useAuth();
  const [secret, setSecret] = useState<string | null>(null);
  const [uri, setUri] = useState<string | null>(null);
  const [code, setCode] = useState('');
  const [message, setMessage] = useState<string | null>(null);

  const enroll = async () => {
    const res = await apiClient.post('/auth/mfa/enroll');
    setSecret(res.data.data.secret);
    setUri(res.data.data.provisioning_uri);
    setMessage(null);
  };

  const confirm = async (e: FormEvent) => {
    e.preventDefault();
    await apiClient.post('/auth/mfa/confirm', { code });
    setMessage('MFA enabled successfully.');
    setSecret(null);
    await refreshProfile();
  };

  return (
    <div className="max-w-xl space-y-6">
      <h1 className="text-xl font-bold">{t('nav.security')}</h1>

      <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-6 space-y-4">
        <div className="flex items-center justify-between">
          <div className="flex items-center gap-2 font-semibold">
            <ShieldCheck className="h-5 w-5 text-[var(--brand-primary)]" />
            <span>TOTP Multi-Factor Authentication (RFC 6238)</span>
          </div>
          <span
            className={`px-2.5 py-0.5 rounded-full text-xs font-semibold ${
              user?.mfa_enabled
                ? 'bg-emerald-500/15 text-[var(--clinical-normal)]'
                : 'bg-amber-500/15 text-[var(--clinical-high)]'
            }`}
          >
            {user?.mfa_enabled ? 'ENABLED' : 'NOT ENABLED'}
          </span>
        </div>

        {!user?.mfa_enabled && !secret && (
          <button
            type="button"
            onClick={() => void enroll()}
            className="px-4 py-2 rounded-lg bg-[var(--brand-primary)] text-white text-sm font-semibold"
          >
            {t('actions.enrollMfa')}
          </button>
        )}

        {secret && (
          <form onSubmit={confirm} className="space-y-4 pt-2 border-t border-[var(--border-default)]">
            <div className="text-xs space-y-1">
              <div className="text-[var(--text-secondary)]">Secret Key (Base32):</div>
              <div className="p-2 rounded bg-[var(--bg-subtle)] font-mono">
                <Bdi>{secret}</Bdi>
              </div>
              {uri && (
                <div className="text-[11px] text-[var(--text-secondary)] break-all">
                  <Bdi>{uri}</Bdi>
                </div>
              )}
            </div>
            <div className="flex gap-2">
              <input
                required
                maxLength={6}
                dir="ltr"
                placeholder="123456"
                value={code}
                onChange={(e) => setCode(e.target.value)}
                className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm tabular-nums"
              />
              <button
                type="submit"
                className="px-4 py-2 rounded-lg bg-[var(--brand-primary)] text-white text-sm font-semibold"
              >
                {t('actions.confirmMfa')}
              </button>
            </div>
          </form>
        )}

        {message && <div className="text-xs text-[var(--clinical-normal)] font-semibold">{message}</div>}
      </div>
    </div>
  );
}
