import { useState, type ReactNode } from 'react';
import { NavLink } from 'react-router-dom';
import { useTranslation } from 'react-i18next';
import {
  Activity,
  BedDouble,
  Building2,
  ClipboardList,
  FileSearch,
  Globe,
  HeartPulse,
  LogOut,
  Moon,
  Scissors,
  ShieldCheck,
  ShieldEllipsis,
  Siren,
  Stethoscope,
  Sun,
  Users,
} from 'lucide-react';
import { useAuth } from '../app/AuthProvider';
import { applyDocumentDirection } from '../shared/i18n';
import { Bdi } from '../shared/components/Bdi';

interface NavItem {
  to: string;
  labelKey: string;
  icon: typeof Activity;
  requiredPermission?: string;
}

const NAV_ITEMS: NavItem[] = [
  { to: '/', labelKey: 'nav.dashboard', icon: Activity },
  { to: '/reception', labelKey: 'nav.reception', icon: ClipboardList, requiredPermission: 'opd.appointment.view' },
  { to: '/patients', labelKey: 'nav.patients', icon: HeartPulse, requiredPermission: 'patient.record.view' },
  { to: '/doctor', labelKey: 'nav.doctor', icon: Stethoscope, requiredPermission: 'emr.note.view' },
  { to: '/er', labelKey: 'nav.er', icon: Siren, requiredPermission: 'er.visit.view' },
  { to: '/ipd', labelKey: 'nav.ipd', icon: BedDouble, requiredPermission: 'ipd.bed.view' },
  { to: '/or', labelKey: 'nav.or', icon: Scissors, requiredPermission: 'or.surgery.view' },
  { to: '/tenancy', labelKey: 'nav.tenancy', icon: Building2, requiredPermission: 'tenancy.hospital.view' },
  { to: '/users', labelKey: 'nav.users', icon: Users, requiredPermission: 'identity.user.view' },
  { to: '/roles', labelKey: 'nav.roles', icon: ShieldCheck, requiredPermission: 'identity.role.view' },
  { to: '/audit', labelKey: 'nav.audit', icon: FileSearch, requiredPermission: 'audit.log.view' },
  { to: '/security', labelKey: 'nav.security', icon: ShieldEllipsis },
];

export function EnterpriseShell({ children }: { children: ReactNode }) {
  const { t, i18n } = useTranslation();
  const { user, hasPermission, logout } = useAuth();
  const [dark, setDark] = useState(false);

  const toggleLanguage = () => {
    const next = i18n.language === 'ar' ? 'en' : 'ar';
    void i18n.changeLanguage(next);
    applyDocumentDirection(next);
  };

  const toggleTheme = () => {
    const next = !dark;
    setDark(next);
    document.documentElement.classList.toggle('dark', next);
  };

  const visibleItems = NAV_ITEMS.filter(
    (item) => !item.requiredPermission || hasPermission(item.requiredPermission),
  );

  const orgName =
    i18n.language === 'ar' ? user?.organization?.name_ar : user?.organization?.name_en;

  return (
    <div className="min-h-screen flex bg-[var(--bg-canvas)] text-[var(--text-primary)]">
      {/* Dynamic RBAC Sidebar */}
      <aside className="w-64 shrink-0 border-e border-[var(--border-default)] bg-[var(--bg-surface)] flex flex-col">
        <div className="p-5 border-b border-[var(--border-default)]">
          <div className="flex items-center gap-2.5">
            <span className="h-9 w-9 rounded-lg bg-[var(--brand-primary)] text-white flex items-center justify-center font-bold">
              SC
            </span>
            <div className="min-w-0">
              <div className="font-bold text-sm truncate">{t('brand')}</div>
              <div className="text-xs text-[var(--text-secondary)] truncate">{t('brandSub')}</div>
            </div>
          </div>
        </div>

        <nav className="flex-1 p-3 space-y-1" aria-label="Primary Navigation">
          {visibleItems.map((item) => {
            const Icon = item.icon;
            return (
              <NavLink
                key={item.to}
                to={item.to}
                end={item.to === '/'}
                className={({ isActive }) =>
                  `flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors ${
                    isActive
                      ? 'bg-[var(--brand-primary)] text-white'
                      : 'text-[var(--text-secondary)] hover:bg-[var(--bg-subtle)] hover:text-[var(--text-primary)]'
                  }`
                }
              >
                <Icon className="h-4 w-4 shrink-0" />
                <span className="truncate">{t(item.labelKey)}</span>
              </NavLink>
            );
          })}
        </nav>

        <div className="p-4 border-t border-[var(--border-default)] text-xs space-y-1">
          <div className="font-semibold truncate">
            {i18n.language === 'ar' ? user?.full_name_ar || user?.name : user?.full_name_en || user?.name}
          </div>
          <div className="text-[var(--text-secondary)] truncate">
            <Bdi>{user?.email}</Bdi>
          </div>
        </div>
      </aside>

      {/* Main Column */}
      <div className="flex-1 flex flex-col min-w-0">
        <header className="h-16 border-b border-[var(--border-default)] bg-[var(--bg-surface)] px-6 flex items-center justify-between gap-4">
          <div className="flex items-center gap-3 min-w-0">
            <span className="px-2.5 py-1 rounded-md text-xs font-semibold bg-[var(--bg-subtle)] border border-[var(--border-default)] truncate">
              {orgName || 'Platform Scope'}
            </span>
            {user?.organization?.default_currency && (
              <span className="px-2 py-0.5 rounded text-xs font-medium bg-emerald-500/10 text-[var(--clinical-normal)]">
                <Bdi>{user.organization.default_currency}</Bdi>
              </span>
            )}
          </div>

          <div className="flex items-center gap-2">
            <button
              type="button"
              onClick={toggleLanguage}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[var(--border-default)] text-xs font-medium hover:bg-[var(--bg-subtle)]"
            >
              <Globe className="h-3.5 w-3.5" />
              <span>{t('actions.switchLang')}</span>
            </button>

            <button
              type="button"
              onClick={toggleTheme}
              aria-label={t('actions.toggleTheme')}
              className="p-2 rounded-lg border border-[var(--border-default)] hover:bg-[var(--bg-subtle)]"
            >
              {dark ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
            </button>

            <button
              type="button"
              onClick={() => void logout()}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[var(--border-default)] text-xs font-medium text-[var(--clinical-critical)] hover:bg-red-500/10"
            >
              <LogOut className="h-3.5 w-3.5" />
              <span>{t('actions.signOut')}</span>
            </button>
          </div>
        </header>

        <main className="flex-1 p-6 overflow-auto">{children}</main>
      </div>
    </div>
  );
}
