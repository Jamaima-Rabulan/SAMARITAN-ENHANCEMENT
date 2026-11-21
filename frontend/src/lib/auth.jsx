
import { createContext, useContext, useEffect, useState } from 'react';
import { api, getToken, setToken } from './api';

const AuthCtx = createContext(null);

const IDLE_LIMIT = 5 * 60 * 1000;
const WARNING_TIME = 4 * 60 * 1000;
const HEARTBEAT_INTERVAL = 60 * 1000;

const ACTIVITY_KEY = 'samaritan_last_activity';
const SESSION_KEY = 'samaritan_activity_session';

// Keep only a non-secret session marker in sessionStorage.
// Never duplicate the actual authentication token there.
const sessionMarker = (token) => {
  if (!token) return null;

  // This is a change detector, not   a cryptographic hash.
  let hash = 2166136261;

  for (let i = 0; i < token.length; i += 1) {
    hash ^= token.charCodeAt(i);
    hash = Math.imul(hash, 16777619);
  }

  return `${token.length}:${(hash >>> 0).toString(16)}`;
};

const clearActivity = () => {
  sessionStorage.removeItem(ACTIVITY_KEY);
  sessionStorage.removeItem(SESSION_KEY);
};

const initializeActivity = (token) => {
  const marker = sessionMarker(token);

  if (!marker) {
    clearActivity();
    return Date.now();
  }

  const savedMarker = sessionStorage.getItem(SESSION_KEY);

  if (savedMarker !== marker) {
    const now = Date.now();

    sessionStorage.setItem(SESSION_KEY, marker);
    sessionStorage.setItem(ACTIVITY_KEY, String(now));

    return now;
  }

  const saved = Number(sessionStorage.getItem(ACTIVITY_KEY));
  const now = Date.now();

  if (!Number.isFinite(saved) || saved <= 0 || saved > now) {
    sessionStorage.setItem(ACTIVITY_KEY, String(now));
    return now;
  }

  return saved;
};

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [ready, setReady] = useState(false);
  const [idleWarning, setIdleWarning] = useState(false);

  useEffect(() => {
    const token = getToken();

    if (!token) {
      clearActivity();
      setReady(true);
      return;
    }

    // Check the stored idle time before validating the session.
    // A refresh must not restart an already expired timer.
    const lastActivity = initializeActivity(token);

    if (Date.now() - lastActivity >= IDLE_LIMIT) {
      setToken(null);
      clearActivity();
      setReady(true);
      return;
    }

    let cancelled = false;

    api('/auth/me')
      .then((data) => {
        if (!cancelled && getToken() === token) {
          setUser(data.user);
        }
      })
      .catch(() => {
        if (!cancelled && getToken() === token) {
          setToken(null);
          clearActivity();
        }
      })
      .finally(() => {
        if (!cancelled) {
          setReady(true);
        }
      });

    return () => {
      cancelled = true;
    };
  }, []);

  const login = async (email, password) => {
    const data = await api('/auth/login', {
      method: 'POST',
      body: { email, password },
    });

    if (data.requires_2fa) {
      return data;
    }

    setToken(data.token);
    initializeActivity(data.token);
    setIdleWarning(false);
    setUser(data.user);

    return data.user;
  };

  const adopt = (token, nextUser) => {
    setToken(token);
    initializeActivity(token);
    setIdleWarning(false);
    setUser(nextUser);
  };

  const logout = async () => {
    const token = getToken();

    // Start the server logout while the token is still available.
    const request = token
      ? api('/auth/logout', { method: 'POST' })
      : Promise.resolve();

    // Clear the local session immediately.
    setToken(null);
    clearActivity();
    setIdleWarning(false);
    setUser(null);

    await request.catch(() => {});
  };

  useEffect(() => {
    if (!user || !getToken()) return;

    const activeToken = getToken();

    let lastActivity = initializeActivity(activeToken);
    let lastHeartbeat = Date.now();
    let heartbeatPending = false;
    let warningShown = false;
    let expired = false;

    const isCurrentSession = () =>
      getToken() === activeToken;

    const expireSession = () => {
      if (expired || !isCurrentSession()) return;

      expired = true;

      // Request server-side revocation before clearing the token.
      const request = api('/auth/logout', {
        method: 'POST',
      });

      setToken(null);
      clearActivity();
      setIdleWarning(false);
      setUser(null);

      request.catch(() => {});
    };

    const sendHeartbeat = async () => {
      if (
        expired ||
        heartbeatPending ||
        !isCurrentSession()
      ) {
        return;
      }

      // Do not renew a session that is already locally idle.
      if (Date.now() - lastActivity >= IDLE_LIMIT) {
        expireSession();
        return;
      }

      heartbeatPending = true;

      try {
        await api('/auth/heartbeat', {
          method: 'POST',
        });

        if (!expired && isCurrentSession()) {
          lastHeartbeat = Date.now();
        }
      } catch (error) {
        if (error?.status === 401 && isCurrentSession()) {
          expired = true;

          setToken(null);
          clearActivity();
          setIdleWarning(false);
          setUser(null);
        }
      } finally {
        heartbeatPending = false;
      }
    };

    const onActivity = () => {
      if (
        expired ||
        !isCurrentSession() ||
        document.visibilityState === 'hidden'
      ) {
        return;
      }

      const now = Date.now();

      // Check expiry BEFORE recording new activity.
      // Returning to an expired tab must not revive it.
      if (now - lastActivity >= IDLE_LIMIT) {
        expireSession();
        return;
      }

      lastActivity = now;
      sessionStorage.setItem(ACTIVITY_KEY, String(now));

      warningShown = false;
      setIdleWarning(false);

      if (now - lastHeartbeat >= HEARTBEAT_INTERVAL) {
        sendHeartbeat();
      }
    };

    const checkIdle = () => {
      if (expired || !isCurrentSession()) return;

      const idleTime = Date.now() - lastActivity;

      if (idleTime >= IDLE_LIMIT) {
        expireSession();
        return;
      }

      if (idleTime >= WARNING_TIME && !warningShown) {
        warningShown = true;
        setIdleWarning(true);
      }
    };

    const events = [
      'mousemove',
      'keydown',
      'click',
      'touchstart',
      'scroll',
    ];

    events.forEach((event) => {
      window.addEventListener(event, onActivity, {
        passive: true,
      });
    });

    const onVisibilityChange = () => {
      if (document.visibilityState === 'visible') {
        // Re-check the timer without treating tab focus
        // itself as user activity.
        checkIdle();
      }
    };

    document.addEventListener(
      'visibilitychange',
      onVisibilityChange
    );

    const timer = window.setInterval(checkIdle, 1000);

    // Handle a session that was already near expiry
    // when this effect started.
    checkIdle();

    return () => {
      window.clearInterval(timer);

      events.forEach((event) => {
        window.removeEventListener(event, onActivity);
      });

      document.removeEventListener(
        'visibilitychange',
        onVisibilityChange
      );
    };
  }, [user]);

  return (
    <AuthCtx.Provider
      value={{
        user,
        ready,
        login,
        logout,
        adopt,
      }}
    >
      {children}

      {user && idleWarning && (
        <div
          role="alert"
          aria-live="assertive"
          style={{
            position: 'fixed',
            bottom: 24,
            right: 24,
            zIndex: 9999,
            padding: '16px 20px',
            borderRadius: 10,
            background: '#7f1d1d',
            color: '#ffffff',
            boxShadow: '0 8px 24px rgba(0,0,0,0.25)',
            maxWidth: 340,
          }}
        >
          <strong>Session Expiring</strong>

          <p style={{ margin: '8px 0 0' }}>
            Your session will expire in less than 1 minute
            due to inactivity. Move your mouse or press
            a key to stay signed in.
          </p>
        </div>
      )}
    </AuthCtx.Provider>
  );
}

export const useAuth = () => useContext(AuthCtx);

export const homeFor = (role) =>
  role === 'driver'
    ? '/services'
    : role === 'customer'
      ? '/member'
      : ['admin', 'superadmin'].includes(role)
        ? '/staff'
        : role === 'manager'
          ? '/staff'
          : role === 'agent'
            ? '/agent'
            : '/assistant';
