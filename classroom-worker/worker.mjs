// Only Laravel issues tickets. Never put them in a URL, logs or persistent storage.
const enc = new TextEncoder();
const denied = () => new Response(null, { status: 403 });

export default {
    async fetch(request, env) {
        if (request.headers.get('Upgrade')?.toLowerCase() !== 'websocket'
            || !env.ALLOWED_ORIGINS.split(',').includes(request.headers.get('Origin'))
            || !(env.CLASSROOM_SOCKET_SECRET?.length >= 32)) return denied();
        const ticket = request.headers.get('Sec-WebSocket-Protocol') || '';
        if (!/^[gb]\d{1,20}\.[ts]\.\d{1,20}\.\d{10}\.[a-f0-9]{64}$/.test(ticket)) return denied();
        const [room, role, id, expiry, signature] = ticket.split('.');
        const until = Number(expiry) * 1000;
        if (until <= Date.now() || until > Date.now() + 310000) return denied();
        const key = await crypto.subtle.importKey('raw', enc.encode(env.CLASSROOM_SOCKET_SECRET),
            {name:'HMAC', hash:'SHA-256'}, false, ['verify']);
        const bytes = Uint8Array.from(signature.match(/../g), s => parseInt(s, 16));
        if (!await crypto.subtle.verify('HMAC', key, bytes, enc.encode(ticket.slice(0,-65)))) return denied();

        const headers = new Headers(request.headers);
        headers.set('X-Classroom', JSON.stringify({ room, role, id, until }));
        return env.ROOM.get(env.ROOM.idFromName(room)).fetch(new Request(request, { headers }));
    }
};

function ink(m, role) {
    const index = v => Number.isInteger(v) && v >= 0 && v < 250;
    if (m.cancel === true) return {cancel:true};
    if (index(m.remove)) return {remove:m.remove};
    if (!index(m.index) || !Number.isInteger(m.offset) || m.offset < 0 ||
        !Number.isInteger(m.page) || m.page < 0 || m.page > 4 ||
        !(role === 's' ? ['blue'] : ['red','green','highlight']).includes(m.color) ||
        !Array.isArray(m.points) || !m.points.length || m.offset + m.points.length > 6000 ||
        !m.points.every(p => Array.isArray(p) && p.length === 2 &&
            p.every(n => Number.isInteger(n) && n >= 0 && n <= 1000))) return null;
    return {index:m.index, offset:m.offset, page:m.page, color:m.color, points:m.points};
}

export class Room {
    constructor(ctx, env) {
        this.env = env;
        this.ctx = ctx;
        this.rates = new WeakMap();
    }
    fetch(request) {
        const {room, role, id, until} = JSON.parse(request.headers.get('X-Classroom'));
        const [client, server] = Object.values(new WebSocketPair());
        this.ctx.acceptWebSocket(server, [role, role + id]);
        server.serializeAttachment({room,role,id,until});
        return new Response(null, {status:101, webSocket:client, headers:{
            'Sec-WebSocket-Protocol': request.headers.get('Sec-WebSocket-Protocol')
        }});
    }
    async webSocketMessage(socket, raw) {
        const {room,role,id,until} = socket.deserializeAttachment();
        if (Date.now() >= until) return socket.close(4001, 'Expired');
        const board = room.startsWith('b');
        if (typeof raw !== 'string' || raw.length > (board ? 80000 : 256)) return socket.close(1009);
        const second = Math.floor(Date.now()/1000);
        const rate = this.rates.get(socket);
        const count = rate?.second === second ? rate.count + 1 : 1;
        this.rates.set(socket, {second,count});
        if (count > (board ? 80 : 12)) return socket.close(4008, 'Slow down');
        let m;
        try { m = JSON.parse(raw); } catch { return; }
        if (!m || typeof m !== 'object') return;
        let target = role === 's' ? 't' : 's', event;
        if (board) {
            const stroke = m.kind === 'ink' && ink(m, role);
            if (!stroke) return;
            event = {kind:'ink',board:Number(room.slice(1)), ...stroke};
        } else if (m.kind === 'position' || m.kind === 'hand') {
            // A student's own transient display only. Never relay answer text or a client-supplied identity.
            if (role !== 's' || typeof m.attempt !== 'string' ||
                !/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i.test(m.attempt) ||
                !Number.isInteger(m.question) || m.question < 1 || m.question > 100) return;
            event = {kind:m.kind, student:Number(id), attempt:m.attempt, question:m.question};
            if (m.kind === 'position') {
                if (typeof m.boxes !== 'string' || !/^[01]{1,100}$/.test(m.boxes) || m.question > m.boxes.length) return;
                event.boxes = m.boxes;
            } else {
                if (typeof m.raised !== 'boolean') return;
                event.raised = m.raised;
            }
        } else {
            // Saved data is fetched from authenticated Laravel endpoints.
            if (role === 't') {
                if (m.kind !== 'state' || !Number.isSafeInteger(m.to) || m.to < 1) return;
                target += m.to;
            }
            if (m.kind === 'state') {
                event = {kind:'state'};
                if (role === 't' && m.invite) {
                    const invite = await this.verifyInvite(m.invite, room, id, m.to);
                    if (invite) event.invite = invite;
                }
            }
            else if (m.kind === 'progress') event = {kind:'progress', student:Number(id), saved:m.saved === true};
            else return;
            if (role === 's') event.student = Number(id);
        }
        const message = JSON.stringify(event);
        for (const peer of this.ctx.getWebSockets(target)) {
            if (peer.deserializeAttachment().until <= Date.now()) peer.close(4001, 'Expired');
            else if (peer.readyState === 1) peer.send(message);
        }
    }
    async verifyInvite(ticket, room, tutor, student) {
        if (typeof ticket !== 'string') return;
        const [kind, scope, from, to, attempt, question, board, expires, signature] = ticket.split('.');
        if (kind !== 'invite' || scope !== room || from !== tutor || to !== String(student) ||
            !(Number(expires) * 1000 > Date.now()) || !/^[a-f0-9]{64}$/.test(signature)) return;
        const key = await crypto.subtle.importKey('raw', enc.encode(this.env.CLASSROOM_SOCKET_SECRET),
            {name:'HMAC',hash:'SHA-256'},false,['verify']);
        const bytes = Uint8Array.from(signature.match(/../g), s => parseInt(s,16));
        if (await crypto.subtle.verify('HMAC',key,bytes,enc.encode(ticket.slice(0,-65)))) {
            return {attempt, number:Number(question), id:Number(board)};
        }
    }
    webSocketClose(socket, code, reason) {
        if (socket.readyState !== 3) socket.close(1000);
    }
}
