import { onBeforeUnmount, ref, watch } from 'vue';
import api from '../api';
import { useClassroomSocket } from './classroomSocket';

// Preserve the loopback demo without connecting it to a real classroom.
const demo = /^http:\/\/(?:localhost|127\.0\.0\.1):809[6-9]$/.test(window.location.origin)
    ? window.classroomDemo : null;
const events = demo?.events || new EventTarget();
const dispatch = message => events.dispatchEvent(new CustomEvent(message.kind, {detail:message}));
let channel;
export const isPaired = () => !!(demo?.ready || channel?.ready.value);
export function sendClassPreview(event) {
    channel?.send(event);
}

export function useClassChannel(scope) {
    if (demo) return;
    let opened = false;
    const own = useClassroomSocket(scope, dispatch, connected => {
        if (connected && opened) dispatch({kind:'state',action:'connection'});
        if (connected) opened = true;
    });
    channel = own;
    onBeforeUnmount(() => { if (channel === own) channel = null; });
    return own.ready;
}

export function onClassEvent(kind, callback) {
    const listener = event => callback(event.detail);
    events.addEventListener(kind, listener);
    onBeforeUnmount(() => events.removeEventListener(kind, listener));
}

// Authoritative changes still trigger reconciliation after Laravel accepts the write.
{
    let lastPosition;
    api.interceptors.response.use(response => {
        const { method, url, data } = response.config;
        if (!isPaired() || !url.startsWith('/test-papers/') || method === 'get') return response;
        if (url.endsWith('/presence') || url.includes('/classroom/')) {
            const input = typeof data === 'string' ? JSON.parse(data) : data;
            if (url.endsWith('/presence')) {
                const position = [input.id, input.question, !!input.paused].join('/');
                if (position !== lastPosition) (demo || channel).send({kind:'progress'});
                lastPosition = position;
            } else if (input.action && input.action !== 'draw') {
                if (demo) demo.send({kind:'state', action:input.action, endpoint:url});
                else channel.send({kind:'state',to:response.data.student_id,invite:response.data.invite_ticket});
            }
        } else if (method === 'put' || url.endsWith('/submit')) {
            (demo || channel).send({kind:'progress', saved:true});
        }
        return response;
    });
}

// Render only the other participant's transient layer. It never enters our answer or save payload.
export function useLiveInk(board, joined, own, persisted) {
    const preview = ref(null);
    const ink = demo || useClassroomSocket(() => joined.value && {board:board.value.id}, dispatch,
        () => reset());
    let pending, timer, expiry, offset = 0;
    function send(message) {
        if (joined.value) ink.send({kind:'ink', board:board.value.id, ...message});
    }
    function reset() {
        clearTimeout(timer);
        clearTimeout(expiry);
        pending = null;
        offset = 0;
        preview.value = null;
    }
    watch(() => joined.value && board.value.id, reset);
    onBeforeUnmount(reset);
    onClassEvent('state', event => { if (event.action === 'connection') reset(); });
    function flush() {
        timer = null;
        if (!pending) return;
        const {page,color,points} = pending;
        send({index:own.value.length, page,color,offset,points:points.slice(offset)});
        offset = points.length;
    }
    function stream(stroke) {
        if (!joined.value || !(demo ? demo.ready : ink.ready.value)) return;
        if (pending !== stroke) {
            pending = stroke;
            offset = 0;
            flush();
        } else if (!timer) timer = setTimeout(flush, 35);
    }
    function commit(next) {
        clearTimeout(timer);
        pending = timer = null;
        if (!joined.value || !(demo ? demo.ready : ink.ready.value)) return;
        if (next.length > own.value.length) {
            // A complete final stroke also repairs an interrupted preview.
            send({index:own.value.length, ...next.at(-1), offset:0});
        } else if (next.length < own.value.length) {
            const remaining = new Set(next);
            const removed = own.value.flatMap((stroke, index) => remaining.has(stroke) ? [] : [index]);
            // Remove from the end to keep the receiver's stroke indices aligned.
            // Very large edits reconcile through the normal saved-board refresh.
            if (removed.length <= 24) {
                for (const index of removed.reverse()) send({remove:index});
            }
        } else send({cancel:own.value.length});
    }
    onClassEvent('ink', event => {
        if (!joined.value || event.board !== board.value.id) return;
        const layer = [...(preview.value || persisted.value)];
        if (Number.isInteger(event.cancel)) layer.splice(event.cancel);
        else if (Number.isInteger(event.remove)) layer.splice(event.remove,1);
        else {
            const {index,offset,page,color,points} = event;
            if (index > layer.length || !Array.isArray(points)) return;
            const previous = layer[index]?.points || [];
            if (offset > previous.length) return;
            layer[index] = {page,color,points:previous.slice(0,offset).concat(points)};
        }
        preview.value = layer;
        clearTimeout(expiry);
        // Laravel periodically reconciles the board, even after a dropped packet or failed write.
        expiry = setTimeout(() => { preview.value = null; }, 7500);
    });
    return { preview, stream, commit, connected: demo ? ref(demo.ready) : ink.ready };
}
