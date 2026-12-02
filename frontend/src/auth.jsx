import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { api, getToken, setToken } from './api.js';

const AuthContext = createContext(null);
export const useAuth = () => useContext(AuthContext);

const LOGGED_OUT = { loading: false, type: null, user: null };

export function AuthProvider({ children }) {
  // If a token is saved, ask the API who it belongs to before showing any page.
  const [state, setState] = useState({ loading: !!getToken(), type: null, user: null });

  useEffect(() => {
    if (!getToken()) return;
    api.get('/auth/me')
      .then((d) => setState({ loading: false, type: d.type, user: d.user }))
      .catch(() => { setToken(null); setState(LOGGED_OUT); });
  }, []);

  useEffect(() => {
    const expired = () => { setToken(null); setState(LOGGED_OUT); };
    window.addEventListener('auth:expired', expired);
    return () => window.removeEventListener('auth:expired', expired);
  }, []);

  const login = useCallback((d) => {
    setToken(d.token);
    setState({ loading: false, type: d.type, user: d.user });
  }, []);

  const logout = useCallback(() => {
    setToken(null);
    setState(LOGGED_OUT);
  }, []);

  const value = useMemo(() => ({ ...state, login, logout }), [state, login, logout]);
  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
