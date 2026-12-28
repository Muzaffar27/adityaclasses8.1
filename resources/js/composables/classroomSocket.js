import { onBeforeUnmount, ref, watch } from 'vue';
import api from '../api';

// Respect the shared classroom read budget without delaying answer writes.
let resumeAt = 0;
export function syncDelay(error) {
    if (error?.response?.status === 429) {
        const seconds = Number(error.response.headers?.['retry-after']) || 5;
        resumeAt = Math.max(resumeAt, Date.now() + seconds * 1000 + 250);
    }
    return Math.max(0, resumeAt - Date.now());
}

// Each view owns its sockets. Hidden tabs stop renewing and reconcile on return.
export function useClassroomSocket(scope, receive, status) {
    const ready = ref(false);
    const visible = ref(!document.hidden);
    const visibility = () => { visible.value = !document.hidden; };
    document.addEventListener('visibilitychange', visibility);
    let sockets = [];
    function setReady(value) {
        if (ready.value === value) return;
        ready.value = value;
        status?.(value);
    }
    // Compare scope by value. Poll responses replace objects even when IDs stay the same.
    const stop = watch(() => JSON.stringify(visible.value && scope()), (key, previous, cleanup) => {
        if (!key) return;
        const target = JSON.parse(key);
        if (!target) return;
        let stopped = false, retry, timeout, failures = 0;
        function close() {
            clearTimeout(timeout);
            setReady(false);
            for (const socket of sockets) {
                socket.onclose = socket.onmessage = socket.onopen = null;
                socket.close();
            }
            sockets = [];
        }
        cleanup(() => { stopped = true; clearTimeout(retry); close(); });
        function reconnect(renew = false) {
            if (stopped) return;
            close();
            clearTimeout(retry);
            const wait = renew ? 0 : Math.min(60000, 1500 * 2 ** failures++) * (1 + Math.random());
            retry = setTimeout(connect, Math.max(wait, syncDelay()));
        }
        async function connect() {
            if (syncDelay()) { retry = setTimeout(connect, syncDelay()); return; }
            try {
                const {data} = await api.post('/test-papers/socket', target, {background:true, timeout:6000});
                if (stopped || !data.tickets?.length) return;
                timeout = setTimeout(() => reconnect(), 9000);
                for (const ticket of data.tickets) {
                    const socket = new WebSocket(data.url, ticket);
                    sockets.push(socket);
                    socket.onclose = () => reconnect();
                    socket.onopen = () => {
                        if (!sockets.every(s => s.readyState === WebSocket.OPEN)) return;
                        clearTimeout(timeout);
                        failures = 0;
                        timeout = setTimeout(() => reconnect(true), 260000 + Math.random()*20000);
                        setReady(true);
                    };
                    socket.onmessage = ({data}) => {
                        let message;
                        try { message = JSON.parse(data); } catch { return; }
                        receive(message);
                    };
                }
            } catch (e) {
                syncDelay(e);
                if (![401,403,404,422].includes(e.response?.status)) reconnect();
            }
        }
        connect();
    }, {immediate:true});
    onBeforeUnmount(() => {
        document.removeEventListener('visibilitychange', visibility);
        stop();
    });
    function send(message) {
        if (!ready.value) return;
        for (const socket of sockets) {
            if (socket.readyState === WebSocket.OPEN && socket.bufferedAmount < 65536) {
                socket.send(JSON.stringify(message));
            }
        }
    }
    return {ready, send};
}
