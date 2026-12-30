import axios from 'axios';

export const apiClient = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api/v1',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
});

let authToken: string | null = null;
let activeHospitalId: string | null = null;
let activeBranchId: string | null = null;

export function setApiAuthToken(token: string | null): void {
  authToken = token;
}

export function setApiTenantHeaders(hospitalPublicId: string | null, branchPublicId: string | null): void {
  activeHospitalId = hospitalPublicId;
  activeBranchId = branchPublicId;
}

apiClient.interceptors.request.use((config) => {
  if (authToken) {
    config.headers.Authorization = `Bearer ${authToken}`;
  }
  if (activeHospitalId) {
    config.headers['X-Hospital-Id'] = activeHospitalId;
  } else {
    delete config.headers['X-Hospital-Id'];
  }
  if (activeBranchId) {
    config.headers['X-Branch-Id'] = activeBranchId;
  } else {
    delete config.headers['X-Branch-Id'];
  }
  config.headers['Accept-Language'] = document.documentElement.lang || 'ar';
  return config;
});

export interface OrganizationDto {
  public_id: string;
  code: string;
  name_ar: string;
  name_en: string;
  deployment_mode: string;
  default_currency: string;
  mrn_prefix: string;
}

export interface DepartmentDto {
  public_id: string;
  code: string;
  name_ar: string;
  name_en: string;
  department_type: string;
  is_clinical: boolean;
}

export interface BranchDto {
  public_id: string;
  code: string;
  name_ar: string;
  name_en: string;
  timezone: string;
  departments?: DepartmentDto[];
}

export interface HospitalDto {
  public_id: string;
  code: string;
  name_ar: string;
  name_en: string;
  currency_code: string;
  license_number?: string | null;
  branches?: BranchDto[];
}

export interface PermissionDto {
  id: number;
  domain: string;
  resource: string;
  action: string;
  key: string;
  description_ar?: string | null;
  description_en?: string | null;
}

export interface RoleDto {
  public_id: string;
  slug: string;
  name_ar: string;
  name_en: string;
  default_data_scope: string;
  is_system: boolean;
  is_read_only: boolean;
  permissions?: PermissionDto[];
}

export interface UserRoleScopeDto {
  id: number;
  data_scope_level: string;
  role?: RoleDto;
  hospital?: HospitalDto | null;
  branch?: BranchDto | null;
  department?: DepartmentDto | null;
}

export interface UserProfileDto {
  public_id: string;
  name: string;
  full_name_ar?: string | null;
  full_name_en?: string | null;
  email: string;
  locale: string;
  status: string;
  is_super_admin: boolean;
  mfa_enabled: boolean;
  organization?: OrganizationDto | null;
  role_scopes?: UserRoleScopeDto[];
}

export interface AuditLogDto {
  public_id: string;
  actor_email: string | null;
  domain: string;
  action: string;
  resource_type: string;
  resource_id: string | null;
  row_hash: string;
  occurred_at: string;
}
