import i18n from '@/shared/i18n';

/** An application/problem+json answer, or a failure to reach the server (status 0). */
export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly code: string,
    detail: string,
    readonly errors: Record<string, string[]> = {},
    readonly correlationId: string | null = null,
  ) {
    super(detail);
  }
}

type Params = Record<string, string | number | undefined>;

let activeSchoolId: number | null = null;

/**
 * The school this tab is showing. It is sent with every school request so the server can refuse it if
 * another tab has since switched schools; it never selects a school (ADR-002).
 */
export function setActiveSchool(id: number | null): void {
  activeSchoolId = id;
}

const isSchoolPath = (path: string) => !/^\/(auth|platform|health)(\/|$)/.test(path);

export function buildUrl(path: string, params: Params = {}): string {
  const query = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== '') query.set(key, String(value));
  }
  if (activeSchoolId !== null && isSchoolPath(path)) query.set('school_id', String(activeSchoolId));
  const text = query.toString();
  return `/api/v1${path}${text ? `${path.includes('?') ? '&' : '?'}${text}` : ''}`;
}

async function request<T>(method: string, path: string, body?: unknown, params?: Params): Promise<T> {
  const headers: Record<string, string> = {
    Accept: 'application/json', 'Accept-Language': i18n.resolvedLanguage ?? 'en', 'X-Client': 'web',
  };
  const isForm = body instanceof FormData;
  if (body !== undefined && !isForm) headers['Content-Type'] = 'application/json';

  let response: Response;
  try {
    response = await fetch(buildUrl(path, params), {
      method, headers, credentials: 'same-origin', body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
    });
  } catch {
    throw new ApiError(0, 'network', i18n.t('errors.network'));
  }

  if (response.status === 204) return undefined as T;
  const payload = await response.json().catch(() => null);
  if (!response.ok) {
    throw new ApiError(response.status, payload?.code ?? 'unknown', payload?.detail ?? i18n.t('errors.unexpected'),
      payload?.errors ?? {}, payload?.correlation_id ?? response.headers.get('X-Correlation-Id'));
  }
  return payload as T;
}

export const api = {
  get: <T>(path: string, params?: Params) => request<T>('GET', path, undefined, params),
  post: <T>(path: string, body?: unknown) => request<T>('POST', path, body ?? {}),
  put: <T>(path: string, body: unknown) => request<T>('PUT', path, body),
  patch: <T>(path: string, body: unknown) => request<T>('PATCH', path, body),
  delete: <T>(path: string) => request<T>('DELETE', path),
};
