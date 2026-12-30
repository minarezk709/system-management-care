import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthProvider, useAuth } from './app/AuthProvider';
import { EnterpriseShell } from './layouts/EnterpriseShell';
import { LoginPage } from './modules/auth/LoginPage';
import { SecurityMfaPage } from './modules/auth/SecurityMfaPage';
import { DashboardPage } from './modules/dashboard/DashboardPage';
import { ReceptionPage } from './modules/reception/ReceptionPage';
import { PatientsPage } from './modules/patients/PatientsPage';
import { DoctorWorkspacePage } from './modules/doctor/DoctorWorkspacePage';
import { EmergencyPage } from './modules/er/EmergencyPage';
import { IpdWardPage } from './modules/ipd/IpdWardPage';
import { OperationTheatrePage } from './modules/or/OperationTheatrePage';
import { TenancyPage } from './modules/tenancy/TenancyPage';
import { UsersPage } from './modules/users/UsersPage';
import { RolesMatrixPage } from './modules/roles/RolesMatrixPage';
import { AuditLogsPage } from './modules/audit/AuditLogsPage';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: { retry: 1, refetchOnWindowFocus: false },
  },
});

function AppRoutes() {
  const { token, loading } = useAuth();

  if (loading) {
    return (
      <div className="min-h-screen flex items-center justify-center text-sm text-[var(--text-secondary)]">
        Loading Enterprise Workspace...
      </div>
    );
  }

  if (!token) {
    return <LoginPage />;
  }

  return (
    <EnterpriseShell>
      <Routes>
        <Route path="/" element={<DashboardPage />} />
        <Route path="/reception" element={<ReceptionPage />} />
        <Route path="/patients" element={<PatientsPage />} />
        <Route path="/doctor" element={<DoctorWorkspacePage />} />
        <Route path="/er" element={<EmergencyPage />} />
        <Route path="/ipd" element={<IpdWardPage />} />
        <Route path="/or" element={<OperationTheatrePage />} />
        <Route path="/tenancy" element={<TenancyPage />} />
        <Route path="/users" element={<UsersPage />} />
        <Route path="/roles" element={<RolesMatrixPage />} />
        <Route path="/audit" element={<AuditLogsPage />} />
        <Route path="/security" element={<SecurityMfaPage />} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </EnterpriseShell>
  );
}

export function App() {
  return (
    <QueryClientProvider client={queryClient}>
      <AuthProvider>
        <BrowserRouter>
          <AppRoutes />
        </BrowserRouter>
      </AuthProvider>
    </QueryClientProvider>
  );
}

export default App;
