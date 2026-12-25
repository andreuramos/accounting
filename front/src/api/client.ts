import { getSession, setSession, type Session } from './session';

const BASE_URL = '/api/';

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    message: string,
  ) {
    super(message);
    this.name = 'ApiError';
  }
}

interface RequestOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  body?: unknown;
  query?: Record<string, string | undefined>;
  /** Send the session token, refreshing it once when it has expired. Default true. */
  auth?: boolean;
}

let refreshing: Promise<Session | null> | null = null;

/** Refreshes the session once, even when several requests find it expired at the same time. */
function refreshSession(): Promise<Session | null> {
  refreshing ??= (async () => {
    const refreshToken = getSession()?.refresh;
    if (!refreshToken) return null;
    const response = await send('refresh', { method: 'POST', body: { refresh_token: refreshToken }, auth: false });
    if (!response.ok) return null;
    const session = (await response.json()) as Session;
    setSession(session);
    return session;
  })().finally(() => {
    refreshing = null;
  });

  return refreshing;
}

function send(path: string, { method = 'GET', body, query, auth = true }: RequestOptions): Promise<Response> {
  const params = new URLSearchParams();
  Object.entries(query ?? {}).forEach(([key, value]) => {
    if (value !== undefined && value !== '') params.set(key, value);
  });
  const search = params.toString();
  const headers: Record<string, string> = {};
  const raw = body instanceof Blob || body instanceof FormData;
  // FormData gets its multipart Content-Type, with the boundary, from the browser
  if (body instanceof Blob) headers['Content-Type'] = body.type || 'application/octet-stream';
  else if (body !== undefined && !raw) headers['Content-Type'] = 'application/json';
  const token = auth ? getSession()?.token : undefined;
  if (token) headers.Authorization = `Bearer ${token}`;

  return fetch(`${BASE_URL}${path}${search ? `?${search}` : ''}`, {
    method,
    headers,
    body: raw ? body : body === undefined ? undefined : JSON.stringify(body),
  });
}

async function toError(response: Response): Promise<ApiError> {
  const text = await response.text();
  let message = text;
  try {
    const parsed = JSON.parse(text) as { error?: string };
    if (parsed.error) message = parsed.error;
  } catch {
    // plain text error
  }
  return new ApiError(response.status, message.trim() || response.statusText);
}

/** Sends a request to the API and returns the raw response, throwing ApiError when it fails. */
export async function request(path: string, options: RequestOptions = {}): Promise<Response> {
  const auth = options.auth ?? true;
  let response = await send(path, options);

  if (response.status === 401 && auth && getSession()) {
    const session = await refreshSession();
    if (!session) {
      setSession(null);
      throw new ApiError(401, 'Your session has expired');
    }
    response = await send(path, options);
  }

  if (!response.ok) throw await toError(response);
  return response;
}

export async function requestJson<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const response = await request(path, options);
  return (await response.json()) as T;
}
