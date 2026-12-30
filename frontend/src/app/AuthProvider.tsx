import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';
import {
  apiClient,
  setApiAuthToken,
  setApiTenantHeaders,
  type UserProfileDto,
  type UserRoleScopeDto,
} from '../shared/api/client';

interface AuthState {
  token: string | null;
  user: UserProfileDto | null;
  scopes: UserRoleScopeDto[];
  permissions: string[];
  activeHospitalId: string | null;
  activeBranchId: string | null;
  loading: boolean;
  login: (email: string, password: string, mfaCode?: string) => Promise<{ requiresMfa: boolean }>;
  logout: () => Promise<void>;
  refreshProfile: () => Promise<void>;
  hasPermission: (key: string) => boolean;
  setActiveScope: (hospitalId: string | null, branchId: string | null) => void;
}

const AuthContext = createContext<AuthState | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [token, setToken] = useState<string | null>(() => sessionStorage.getItem('smc_token'));
  const [user, setUser] = useState<UserProfileDto | null>(null);
  const [scopes, setScopes] = useState<UserRoleScopeDto[]>([]);
  const [permissions, setPermissions] = useState<string[]>([]);
  const [activeHospitalId, setActiveHospitalId] = useState<string | null>(null);
  const [activeBranchId, setActiveBranchId] = useState<string | null>(null);
  const [loading, setLoading] = useState<boolean>(Boolean(token));

  const refreshProfile = useCallback(async () => {
    if (!token) {
      setUser(null);
      setPermissions([]);
      setScopes([]);
      setLoading(false);
      return;
    }

    setApiAuthToken(token);
    setLoading(true);
    try {
      const res = await apiClient.get('/auth/me');
      const payload = res.data.data;
      setUser(payload.user);
      setScopes(payload.scopes ?? []);
      setPermissions(payload.permissions ?? []);
    } catch {
      sessionStorage.removeItem('smc_token');
      setToken(null);
      setApiAuthToken(null);
      setUser(null);
      setPermissions([]);
    } finally {
      setLoading(false);
    }
  }, [token]);

  useEffect(() => {
    void refreshProfile();
  }, [refreshProfile]);

  const login = useCallback(async (email: string, password: string, mfaCode?: string) => {
    const res = await apiClient.post('/auth/login', {
      email,
      password,
      ...(mfaCode ? { mfa_code: mfaCode } : {}),
    });
    const data = res.data.data;
    if (data.requires_mfa) {
      return { requiresMfa: true };
    }
    sessionStorage.setItem('smc_token', data.token);
    setApiAuthToken(data.token);
    setToken(data.token);
    return { requiresMfa: false };
  }, []);

  const logout = useCallback(async () => {
    try {
      if (token) {
        await apiClient.post('/auth/logout');
      }
    } finally {
      sessionStorage.removeItem('smc_token');
      setApiAuthToken(null);
      setApiTenantHeaders(null, null);
      setToken(null);
      setUser(null);
      setScopes([]);
      setPermissions([]);
      setActiveHospitalId(null);
      setActiveBranchId(null);
    }
  }, [token]);

  const hasPermission = useCallback(
    (key: string) => permissions.includes('*') || permissions.includes(key),
    [permissions],
  );

  const setActiveScope = useCallback((hospitalId: string | null, branchId: string | null) => {
    setActiveHospitalId(hospitalId);
    setActiveBranchId(branchId);
    setApiTenantHeaders(hospitalId, branchId);
  }, []);

  return (
    <AuthContext.Provider
      value={{
        token,
        user,
        scopes,
        permissions,
        activeHospitalId,
        activeBranchId,
        loading,
        login,
        logout,
        refreshProfile,
        hasPermission,
        setActiveScope,
      }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthState {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error('useAuth must be used inside AuthProvider');
  }
  return ctx;
}
