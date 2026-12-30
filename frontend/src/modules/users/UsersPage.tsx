import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { UserPlus } from 'lucide-react';
import { apiClient, type RoleDto, type UserProfileDto } from '../../shared/api/client';
import { useAuth } from '../../app/AuthProvider';
import { Bdi } from '../../shared/components/Bdi';

export function UsersPage() {
  const { t, i18n } = useTranslation();
  const { hasPermission } = useAuth();
  const queryClient = useQueryClient();

  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [selectedUserId, setSelectedUserId] = useState('');
  const [selectedRoleId, setSelectedRoleId] = useState('');

  const usersQuery = useQuery({
    queryKey: ['users'],
    queryFn: async () => (await apiClient.get<{ data: UserProfileDto[] }>('/users')).data.data,
  });

  const rolesQuery = useQuery({
    queryKey: ['roles'],
    enabled: hasPermission('identity.role.view'),
    queryFn: async () => (await apiClient.get<{ data: RoleDto[] }>('/roles')).data.data,
  });

  const createUser = useMutation({
    mutationFn: async () => {
      await apiClient.post('/users', { name, full_name_ar: name, full_name_en: name, email, password });
    },
    onSuccess: () => {
      setName('');
      setEmail('');
      setPassword('');
      void queryClient.invalidateQueries({ queryKey: ['users'] });
    },
  });

  const assignScope = useMutation({
    mutationFn: async () => {
      await apiClient.post(`/users/${selectedUserId}/scopes`, {
        role_public_id: selectedRoleId,
      });
    },
    onSuccess: () => {
      setSelectedUserId('');
      setSelectedRoleId('');
      void queryClient.invalidateQueries({ queryKey: ['users'] });
    },
  });

  const onCreate = (e: FormEvent) => {
    e.preventDefault();
    createUser.mutate();
  };

  return (
    <div className="space-y-6">
      <h1 className="text-xl font-bold">{t('users.title')}</h1>

      {hasPermission('identity.user.create') && (
        <form
          onSubmit={onCreate}
          className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 space-y-4"
        >
          <div className="text-sm font-semibold flex items-center gap-2">
            <UserPlus className="h-4 w-4 text-[var(--brand-primary)]" />
            <span>{t('users.addUser')}</span>
          </div>
          <div className="grid grid-cols-1 md:grid-cols-4 gap-3">
            <input
              required
              placeholder={t('tenancy.nameAr')}
              value={name}
              onChange={(e) => setName(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            />
            <input
              required
              type="email"
              dir="ltr"
              placeholder={t('login.email')}
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            />
            <input
              required
              type="password"
              minLength={12}
              dir="ltr"
              placeholder="Password (min 12 chars)"
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
            />
            <button
              type="submit"
              disabled={createUser.isPending}
              className="px-4 py-2 rounded-lg bg-[var(--brand-primary)] text-white text-sm font-semibold"
            >
              {t('actions.create')}
            </button>
          </div>
        </form>
      )}

      {hasPermission('identity.role.assign') && usersQuery.data && rolesQuery.data && (
        <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] p-5 flex flex-wrap items-center gap-3">
          <span className="text-sm font-semibold">{t('users.assignScope')}:</span>
          <select
            value={selectedUserId}
            onChange={(e) => setSelectedUserId(e.target.value)}
            className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
          >
            <option value="">-- User --</option>
            {usersQuery.data.map((u) => (
              <option key={u.public_id} value={u.public_id}>
                {u.email}
              </option>
            ))}
          </select>
          <select
            value={selectedRoleId}
            onChange={(e) => setSelectedRoleId(e.target.value)}
            className="px-3 py-2 rounded-lg border border-[var(--border-default)] bg-[var(--bg-canvas)] text-sm"
          >
            <option value="">-- {t('users.role')} --</option>
            {rolesQuery.data.map((r) => (
              <option key={r.public_id} value={r.public_id}>
                {i18n.language === 'ar' ? r.name_ar : r.name_en}
              </option>
            ))}
          </select>
          <button
            type="button"
            disabled={!selectedUserId || !selectedRoleId || assignScope.isPending}
            onClick={() => assignScope.mutate()}
            className="px-4 py-2 rounded-lg bg-[var(--brand-primary)] text-white text-sm font-semibold disabled:opacity-50"
          >
            {t('actions.save')}
          </button>
        </div>
      )}

      <div className="rounded-xl border border-[var(--border-default)] bg-[var(--bg-surface)] overflow-x-auto">
        <table className="w-full text-sm text-start">
          <thead className="bg-[var(--bg-subtle)] text-xs text-[var(--text-secondary)]">
            <tr>
              <th className="p-3 text-start">{t('tenancy.nameAr')}</th>
              <th className="p-3 text-start">{t('login.email')}</th>
              <th className="p-3 text-start">{t('users.role')}</th>
              <th className="p-3 text-start">MFA</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[var(--border-default)]">
            {usersQuery.data?.map((u) => (
              <tr key={u.public_id}>
                <td className="p-3 font-medium">
                  {i18n.language === 'ar' ? u.full_name_ar || u.name : u.full_name_en || u.name}
                </td>
                <td className="p-3">
                  <Bdi>{u.email}</Bdi>
                </td>
                <td className="p-3">
                  <div className="flex flex-wrap gap-1">
                    {u.role_scopes?.map((s) => (
                      <span
                        key={s.id}
                        className="px-2 py-0.5 rounded text-xs bg-[var(--bg-subtle)] border border-[var(--border-default)]"
                      >
                        {i18n.language === 'ar' ? s.role?.name_ar : s.role?.name_en}
                      </span>
                    ))}
                  </div>
                </td>
                <td className="p-3 text-xs">
                  {u.mfa_enabled ? (
                    <span className="text-[var(--clinical-normal)] font-semibold">ENABLED</span>
                  ) : (
                    <span className="text-[var(--text-secondary)]">OFF</span>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}
