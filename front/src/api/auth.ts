import { requestJson } from './client';
import { setSession, type Session } from './session';

export async function login(email: string, password: string): Promise<void> {
  const session = await requestJson<Session>('login', {
    method: 'POST',
    body: { email, password },
    auth: false,
  });
  setSession(session);
}

export function logout(): void {
  setSession(null);
}
