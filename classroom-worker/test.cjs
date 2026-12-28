// Local only. Requires miniflare 4 and ws 8 on NODE_PATH.
const { Miniflare } = require('miniflare');
const WS = require('ws');
const { once } = require('node:events');
const { createHmac, randomBytes } = require('node:crypto');
const assert = require('node:assert/strict');
const { setTimeout: wait } = require('node:timers/promises');

const origin = 'https://pilot.example.test';
const secret = randomBytes(32).toString('hex');
const mf = new Miniflare({
    host:'127.0.0.1', modules:true, compatibilityDate:'2026-04-01',
    scriptPath:__dirname + '/worker.mjs', modulesRoot:__dirname,
    durableObjects:{ ROOM:{className:'Room',useSQLite:true} },
    bindings:{ ALLOWED_ORIGINS:origin, CLASSROOM_SOCKET_SECRET:secret },
});
const sockets = [];
async function open(room, role, id, seconds = 300, from = origin, key = secret) {
    const payload = [room,role,id,Math.floor(Date.now()/1000)+seconds].join('.');
    const signature = createHmac('sha256',key).update(payload).digest('hex');
    const ws = new WS((await mf.ready).href.replace('http:', 'ws:'), payload+'.'+signature, {origin:from});
    sockets.push(ws);
    ws.messages = [];
    ws.on('message', data => ws.messages.push(JSON.parse(data)));
    await once(ws,'open', {signal:AbortSignal.timeout(5000)});
    return ws;
}
async function test() {
    await assert.rejects(open('b1','s',1,-1), /403/);
    await assert.rejects(open('g1','s',1,200,'https://wrong.example.test'), /403/);
    await assert.rejects(open('b1','s',1,200,origin,'wrong'), /403/);
    const [tutor,student,other,board,partner,outsider] = await Promise.all([
        open('g1','t',3),open('g1','s',1),open('g1','s',2),
        open('b1','t',3),open('b1','s',1),open('b2','s',2),
    ]);
    tutor.send(JSON.stringify({kind:'state',to:1,private:'discard'}));
    student.send(JSON.stringify({kind:'progress',saved:true,to:2}));
    const ink = {kind:'ink',index:0,offset:0,page:0,color:'red',points:[[20,45]]};
    tutor.send(JSON.stringify(ink));
    partner.send(JSON.stringify(ink));
    board.send(JSON.stringify({...ink,points:[[1100,0]]}));
    board.send(JSON.stringify({...ink,board:2}));
    await wait(250);
    assert.deepEqual(student.messages,[{kind:'state'}]);
    assert.deepEqual(tutor.messages,[{kind:'progress',student:1,saved:true}]);
    assert.deepEqual(partner.messages,[{...ink,board:1}]);
    const attempt = '12345678-1234-1234-1234-123456789abc';
    const position = {kind:'position',attempt,question:2,boxes:'100'};
    const hand = {kind:'hand',attempt,question:2,raised:true};
    tutor.send(JSON.stringify(position));
    student.send(JSON.stringify({...position,question:4}));
    student.send(JSON.stringify({...position,boxes:'abc'}));
    student.send(JSON.stringify({...position,student:2,answer:'private',to:2}));
    student.send(JSON.stringify({...hand,student:2}));
    await wait(200);
    assert.deepEqual(tutor.messages.slice(1),[{...position,student:1},{...hand,student:1}]);
    assert.equal(student.messages.length,1);
    for (const ws of [other,board,outsider]) assert.deepEqual(ws.messages,[]);
    const [secondTutor, secondStudent] = await Promise.all([open('g2','t',4),open('g2','s',2)]);
    const issueInvite = room => {
        const payload = ['invite',room,3,1,attempt,2,10,Math.floor(Date.now()/1000)+20].join('.');
        return payload+'.'+createHmac('sha256',secret).update(payload).digest('hex');
    };
    tutor.send(JSON.stringify({kind:'state',to:1,invite:issueInvite('g2')}));
    await wait(100);
    tutor.send(JSON.stringify({kind:'state',to:1,invite:issueInvite('g1')}));
    secondStudent.send(JSON.stringify(position));
    student.send(JSON.stringify(position));
    await wait(200);
    assert.deepEqual(student.messages.slice(1),[{kind:'state'},{kind:'state',invite:{attempt,number:2,id:10}}]);
    assert.deepEqual(secondTutor.messages,[{...position,student:2}]);
    assert.deepEqual(tutor.messages.slice(3),[{...position,student:1}]);
    assert.deepEqual(secondStudent.messages,[]);
    console.log('Passed origin, signature, expiry, targeted events, private ink and input validation.');
}
test().catch(e => {console.error(e); process.exitCode = 1;}).finally(async () => {
    sockets.forEach(s => s.terminate());
    await mf.dispose();
});
