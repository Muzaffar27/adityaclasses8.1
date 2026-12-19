// Read only one local Codex session; never print message content.
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const { spawn } = require('node:child_process');
const readline = require('node:readline');
const { parseArgs } = require('node:util');

async function main() {
    const { values } = parseArgs({ options: { session: { type: 'string' }, since: { type: 'string' }, until: { type: 'string' }, checkpoint: { type: 'boolean' }, help: { type: 'boolean' } } });
    if (values.help) {
        console.log('node scripts/dev-usage.cjs [--session UUID] [--since ISO_TIMESTAMP] [--until ISO_TIMESTAMP] [--checkpoint]');
        return;
    }
    values.session ||= process.env.CODEX_THREAD_ID;
    if (!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(values.session || '')) throw Error('Provide a valid session UUID.');
    if (values.checkpoint && !values.since) throw Error('Checkpoint requires --since with the current task start time.');
    const since = values.since ? Date.parse(values.since) : -Infinity;
    const until = values.until ? Date.parse(values.until) : Infinity;
    if (Number.isNaN(since) || Number.isNaN(until) || since >= until) throw Error('Invalid time interval.');
    const base = process.env.CODEX_HOME || path.join(os.homedir(), '.codex');
    function matchingFiles(dir) {
        if (!fs.existsSync(dir)) return [];
        return fs.readdirSync(dir, { withFileTypes: true }).flatMap(entry => {
            const file = path.join(dir, entry.name);
            if (entry.isDirectory()) return matchingFiles(file);
            return entry.name.endsWith(`${values.session}.jsonl`) || entry.name.endsWith(`${values.session}.jsonl.zst`) ? [file] : [];
        });
    }
    const files = ['sessions', 'archived_sessions'].flatMap(dir => matchingFiles(path.join(base, dir)));
    if (!files.length) throw Error('No matching local session log.');
    const seen = new Set(), turns = new Set(), models = new Map(), limits = [];
    const totals = { input_tokens: 0, cached_input_tokens: 0, output_tokens: 0, reasoning_output_tokens: 0, total_tokens: 0 };
    let first = null, last = null, malformed = 0;
    for (const file of files) {
        const child = file.endsWith('.zst') ? spawn('zstd', ['-dc', '--', file], { windowsHide: true }) : null;
        const finished = child && new Promise(resolve => {
            child.on('error', error => resolve(error));
            child.on('close', code => resolve(code === 0 ? null : Error('zstd decompression failed.')));
        });
        const stream = readline.createInterface({ input: child ? child.stdout : fs.createReadStream(file), crlfDelay: Infinity });
        for await (const line of stream) {
            let record;
            try { record = JSON.parse(line); } catch { malformed++; continue; }
            const time = Date.parse(record.timestamp);
            if (!Number.isFinite(time) || time < since || time >= until) continue;
            const data = record.payload || {};
            if (record.type === 'token_usage_record' && data.response_id && data.usage && !seen.has(data.response_id)) {
                seen.add(data.response_id);
                if (data.turn_id) turns.add(data.turn_id);
                const model = data.model || 'unknown';
                models.set(model, (models.get(model) || 0) + 1);
                for (const key of Object.keys(totals)) totals[key] += Number(data.usage[key] || 0);
                first = first === null ? time : Math.min(first, time);
                last = last === null ? time : Math.max(last, time);
            }
            if (record.type === 'event_msg' && data.type === 'token_count' && data.rate_limits) {
                const { primary, secondary } = data.rate_limits;
                limits.push({ timestamp: record.timestamp, fiveHour: primary?.used_percent, fiveHourReset: primary?.resets_at, weekly: secondary?.used_percent, weeklyReset: secondary?.resets_at });
            }
        }
        if (finished) { const error = await finished; if (error) throw error; }
    }
    limits.sort((a, b) => a.timestamp.localeCompare(b.timestamp));
    if (values.checkpoint) {
        const latest = limits.at(-1);
        const valid = Number.isFinite(latest?.fiveHour) && Number.isFinite(latest?.fiveHourReset);
        // Group small reset timestamp variations; never subtract across a reset.
        const sameWindow = valid ? limits.filter(snapshot => Number.isFinite(snapshot.fiveHour) && Math.abs(snapshot.fiveHourReset - latest.fiveHourReset) < 60) : [];
        const observedUsed = sameWindow.length > 1 ? Math.max(0, latest.fiveHour - sameWindow[0].fiveHour) : null;
        const remaining = valid ? 100 - latest.fiveHour : null;
        const stale = !latest || Date.now() - Date.parse(latest.timestamp) > 10 * 60 * 1000;
        const pause = valid && !stale && (remaining <= 20 || observedUsed >= 25);
        const review = seen.size >= 20 || (observedUsed !== null && observedUsed >= 15);
        const action = pause ? 'PAUSE_AT_SAFE_BOUNDARY' : !valid || stale ? 'UNKNOWN_ALLOWANCE' : review ? 'REVIEW_SCOPE' : 'CONTINUE';
        console.log(JSON.stringify({ action, calls: seen.size, observedUsedPoints: observedUsed, fiveHourRemainingPercent: remaining, weeklyRemainingPercent: Number.isFinite(latest?.weekly) ? 100 - latest.weekly : null, snapshot: latest?.timestamp || null, stale, note: 'Observed account snapshots; usage can lag and include other activity. Checkpoint is advisory.' }));
        return;
    }
    if (!seen.size) throw Error('No response-level usage records in interval; legacy or incomplete logs cannot be reliably measured.');
    console.log(JSON.stringify({ session: values.session, firstResponse: new Date(first).toISOString(), lastResponse: new Date(last).toISOString(), elapsedResponseSpanSeconds: (last - first) / 1000, calls: seen.size, loggedTurns: turns.size, callsPerTurn: turns.size ? seen.size / turns.size : null, totals, uncachedInput: totals.input_tokens - totals.cached_input_tokens, cacheReusePercent: totals.input_tokens ? 100 * totals.cached_input_tokens / totals.input_tokens : null, modelCalls: Object.fromEntries(models), firstAllowanceSnapshot: limits[0] || null, lastAllowanceSnapshot: limits.at(-1) || null, malformedLines: malformed, note: 'Raw tokens include repeated cached input. Reasoning is included in output. Allowance snapshots are account-wide, not a billing ledger.' }, null, 2));
}

main().catch(error => { console.error(error.message); process.exitCode = 1; });
