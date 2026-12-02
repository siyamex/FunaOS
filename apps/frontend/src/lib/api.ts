import { useAppStore } from '@/store/useAppStore';

const API_BASE = import.meta.env.VITE_API_BASE_URL || '/api/v1';

export class ApiError extends Error {
  constructor(
    public status: number,
    public code: string,
    message: string,
    public details?: Record<string, unknown>,
  ) {
    super(message);
  }
}

export async function apiRequest<T>(
  path: string,
  options: RequestInit = {},
): Promise<{ data: T; meta?: Record<string, unknown> }> {
  const { token, activeCompanyId, logout } = useAppStore.getState();

  const headers = new Headers(options.headers);
  headers.set('Accept', 'application/json');
  if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
    headers.set('Content-Type', 'application/json');
  }
  if (token) {
    headers.set('Authorization', `Bearer ${token}`);
  }
  if (activeCompanyId) {
    headers.set('X-Company-Id', activeCompanyId);
  }

  const response = await fetch(`${API_BASE}${path}`, {
    ...options,
    headers,
  });

  const json = await response.json().catch(() => ({}));

  if (!response.ok) {
    if (response.status === 401 && path !== '/auth/login') {
      logout();
    }
    const err = json.error || {};
    throw new ApiError(
      response.status,
      err.code || 'API_ERROR',
      err.message || json.message || `Request failed (${response.status})`,
      err.details,
    );
  }

  return json as { data: T; meta?: Record<string, unknown> };
}

export async function apiDownload(path: string, filename: string): Promise<void> {
  const { token, activeCompanyId } = useAppStore.getState();
  const headers = new Headers();
  if (token) headers.set('Authorization', `Bearer ${token}`);
  if (activeCompanyId) headers.set('X-Company-Id', activeCompanyId);

  const response = await fetch(`${API_BASE}${path}`, { headers });
  if (!response.ok) {
    throw new Error(`Download failed (${response.status})`);
  }

  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.click();
  URL.revokeObjectURL(url);
}
