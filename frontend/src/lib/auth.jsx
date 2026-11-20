import { createContext, useContext, useEffect, useState } from 'react';
import { api, getToken, setToken } from './api';

const AuthCtx = createContext(null);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [ready, setReady] = useState(false);

  useEffect(() => {
    if (!getToken()) { setReady(true); return; }
    api('/auth/me').then((d) => setUser(d.user)).catch(() => setToken(null)).finally(() => setReady(true));
  }, []);

  const login = async (email, password) => {
    const d = await api('/auth/login', { method: 'POST', body: { email, password } });
    if (d.requires_2fa) return d;
    setToken(d.token);
    setUser(d.user);
    return d.user;
  };
  useEffect(() => { if(!user) return; const tick=()=>api('/auth/heartbeat',{method:'POST'}).catch(()=>{}); tick(); const t=setInterval(tick,60000); return ()=>clearInterval(t); },[user]);
  const adopt = (token, u) => { setToken(token); setUser(u); };
  const logout = async () => {
    await api('/auth/logout', { method: 'POST' }).catch(() => {});
    setToken(null);
    setUser(null);
  };

  return <AuthCtx.Provider value={{ user, ready, login, logout, adopt }}>{children}</AuthCtx.Provider>;
}

export const useAuth = () => useContext(AuthCtx);

export const homeFor = (role) =>
  role === 'driver' ? '/services' : role === 'customer' ? '/member' : ['admin', 'superadmin'].includes(role) ? '/staff' : role === 'manager' ? '/staff' : role === 'agent' ? '/agent' : '/assistant';
