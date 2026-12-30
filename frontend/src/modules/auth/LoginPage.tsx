import { useState, type FormEvent } from 'react';
import { useTranslation } from 'react-i18next';
import { Globe, Lock, ShieldCheck } from 'lucide-react';
import { useAuth } from '../../app/AuthProvider';
import { applyDocumentDirection } from '../../shared/i18n';
import { Bdi } from '../../shared/components/Bdi';

export function LoginPage() {
  const { t, i18n } = useTranslation();
  const { login } = useAuth();
  const [email, setEmail] = useState('admin@shifa-cairo.local');
  const [password, setPassword] = useState('ShifaAdmin@2026!');
  const [mfaCode, setMfaCode] = useState('');
  const [requiresMfa, setRequiresMfa] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  const handleSubmit = async (e: FormEvent) => {
    e.preventDefault();
    setError(null);
    setSubmitting(true);
    try {
      const res = await login(email, password, requiresMfa ? mfaCode : undefined);
      if (res.requiresMfa) {
        setRequiresMfa(true);
      }
    } catch (err: unknown) {
      const msg =
        (err as { response?: { data?: { detail?: string } } })?.response?.data?.detail ||
        'Authentication failed.';
      setError(msg);
    } finally {
      setSubmitting(false);
    }
  };

  const toggleLanguage = () => {
    const next = i18n.language === 'ar' ? 'en' : 'ar';
    void i18n.changeLanguage(next);
    applyDocumentDirection(next);
  };

  return (
    <div className="min-h-screen flex items-center justify-center p-6 bg-[var(--bg-canvas)]">
      <div className="w-full max-w-md rounded-2xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-8 shadow-sm space-y-6">
        <div className="flex items-start justify-between gap-4">
          <div className="space-y-1">
            <div className="inline-flex items-center gap-2 text-[var(--brand-primary)] font-bold text-sm">
              <ShieldCheck className="h-5 w-5" />
              <span>{t('brand')}</span>
            </div>
            <h1 className="text-xl font-bold">{t('login.title')}</h1>
            <p className="text-xs text-[var(--text-secondary)]">{t('login.subtitle')}</p>
          </div>
          <button
            type="button"
            onClick={toggleLanguage}
            className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-[var(--border-default)] text-xs"
          >
            <Globe className="h-3.5 w-3.5" />
            <span>{t('actions.switchLang')}</span>
          </button>
        </div>

        {error && (
          <div className="p-3 rounded-lg bg-red-500/10 border border-red-500/30 text-xs text-[var(--clinical-critical)]">
            {error}
          </div>
        )}

        <form onSubmit={handleSubmit} className="space-y-4">
          <div>
            <label className="block text-xs font-medium mb-1.5">{t('login.email')}</label>
            <input
              type="email"
              required
              dir="ltr"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              className="w-full px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm text-start"
            />
          </div>

          <div>
            <label className="block text-xs font-medium mb-1.5">{t('login.password')}</label>
            <input
              type="password"
              required
              dir="ltr"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              className="w-full px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm text-start"
            />
          </div>

          {requiresMfa && (
            <div>
              <label className="block text-xs font-medium mb-1.5">{t('login.mfaCode')}</label>
              <p className="text-xs text-[var(--text-secondary)] mb-2">{t('login.mfaPrompt')}</p>
              <input
                type="text"
                required
                maxLength={6}
                dir="ltr"
                value={mfaCode}
                onChange={(e) => setMfaCode(e.target.value)}
                className="w-full px-3 py-2 rounded-lg border border-[var(--brand-primary)] bg-[var(--bg-canvas)] text-sm tracking-widest tabular-nums"
              />
            </div>
          )}

          <button
            type="submit"
            disabled={submitting}
            className="w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 rounded-lg bg-[var(--brand-primary)] hover:bg-[var(--brand-primary-hover)] text-white text-sm font-semibold disabled:opacity-60"
          >
            <Lock className="h-4 w-4" />
            <span>{t('actions.signIn')}</span>
          </button>
        </form>

        <div className="pt-4 border-t border-[var(--border-default)] space-y-2 text-xs text-[var(--text-secondary)]">
          <div className="font-semibold text-[var(--text-primary)]">{t('login.demoHint')}</div>
          <div className="flex flex-wrap gap-2">
            <button
              type="button"
              onClick={() => {
                setEmail('admin@shifa-cairo.local');
                setPassword('ShifaAdmin@2026!');
              }}
              className="px-2 py-1 rounded bg-[var(--bg-subtle)] hover:underline"
            >
              Shifa Cairo Admin (<Bdi>admin@shifa-cairo.local</Bdi>)
            </button>
            <button
              type="button"
              onClick={() => {
                setEmail('admin@nile-alex.local');
                setPassword('NileAdmin@2026!');
              }}
              className="px-2 py-1 rounded bg-[var(--bg-subtle)] hover:underline"
            >
              Nile Alex Admin (<Bdi>admin@nile-alex.local</Bdi>)
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
