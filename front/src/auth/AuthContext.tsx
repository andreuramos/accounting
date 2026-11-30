import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { login as apiLogin, logout as apiLogout } from '../api/auth';
import { getSession, onSessionChange } from '../api/session';

interface AuthContextValue {
  isAuthenticated: boolean;
  login: (email: string, password: string) => Promise<void>;
  logout: () => void;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const queryClient = useQueryClient();
  const [isAuthenticated, setIsAuthenticated] = useState(() => getSession() !== null);

  useEffect(
    () =>
      onSessionChange((session) => {
        setIsAuthenticated(session !== null);
        // never show one session's data to the next one
        if (!session) queryClient.clear();
      }),
    [queryClient],
  );

  return (
    <AuthContext.Provider value={{ isAuthenticated, login: apiLogin, logout: apiLogout }}>
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth(): AuthContextValue {
  const value = useContext(AuthContext);
  if (!value) throw new Error('useAuth must be used inside AuthProvider');
  return value;
}
