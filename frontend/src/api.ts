export type ApiOptions = {
  token?: string | null;
  tenantSlug?: string | null;
  method?: string;
  body?: unknown;
};

export class ApiError extends Error {
  status: number;
  errors?: Record<string, string[]>;

  constructor(message: string, status: number, errors?: Record<string, string[]>) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
  }
}

export async function api<T>(path: string, options: ApiOptions = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (options.body !== undefined) headers['Content-Type'] = 'application/json';
  if (options.token) headers.Authorization = `Bearer ${options.token}`;
  if (options.tenantSlug) headers['X-Tenant-Slug'] = options.tenantSlug;

  const response = await fetch(`/api/v1${path}`, {
    method: options.method ?? 'GET',
    headers,
    body: options.body === undefined ? undefined : JSON.stringify(options.body),
  });

  const payload = await response.json().catch(() => ({}));
  if (!response.ok) {
    const validationMessage = Object.values(payload.errors ?? {}).flat().join(' ');
    throw new ApiError(String(payload.message ?? validationMessage ?? 'Permintaan gagal.'), response.status, payload.errors);
  }
  return payload as T;
}
