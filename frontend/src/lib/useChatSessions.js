import { useCallback, useEffect, useState } from 'react';
import { api } from './api';

// Returns the user's latest chat session (creating one if none) plus helpers.
export function useChatSessions() {
  const [sessions, setSessions] = useState([]);
  const [active, setActive] = useState(null);

  const refresh = useCallback(async () => {
    const list = await api('/chat/sessions');
    setSessions(list);
    return list;
  }, []);

  const startNew = useCallback(async () => {
    const d = await api('/chat/sessions', { method: 'POST' });
    setActive(d.session_id);
    await refresh();
    return d.session_id;
  }, [refresh]);

  useEffect(() => {
    refresh().then((list) => (list.length ? setActive(list[0].session_id) : startNew()));
  }, [refresh, startNew]);

  return { sessions, active, setActive, startNew, refresh };
}
