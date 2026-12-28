// Estimate relay traffic only. Run with node scripts/classroom-quota.cjs [hours/day] [days/month] [drawing seconds/minute].
const [hours = 8, days = 30, drawing = 15] = process.argv.slice(2).map(Number);
if (![hours, days].every(Number.isInteger) || hours < 1 || hours > 24 || days < 1 || days > 31 ||
    !Number.isFinite(drawing) || drawing < 0 || drawing > 60) {
    throw Error('Expected 1–24 hours, 1–31 days, and 0–60 seconds of drawing per minute.');
}
// One tutor, one group, one recipient per event, <5 KiB. Allow for short-lived tickets.
// One answer transition and one question change/min/student. Each sends a preview and a
// post-save notification. One hand preview, confirmation and reply per ten students/min.
// One shared board at 30 packets/s total. No persistence in the relay.
for (const checks of [10, 0]) {
    const estimate = students => {
        const perHour = Math.ceil(60 * (students * (checks + 4) + 3 * Math.ceil(students / 10) + drawing * 30));
        const rooms = drawing ? 2 : 1;
        const upgrades = (students + 1 + (drawing ? 2 : 0)) * Math.ceil(3600 / 260);
        const requests = upgrades + Math.ceil(perHour / 20);
        return {
            students, perHour, CFdaily: requests * hours, CFmonthly: requests * hours * days,
            CFwholeHoursPerDay: Math.min(24, Math.floor(100000 / requests), Math.floor(13000 / (rooms * 3600 * 0.125))),
            AblyMonthly: 2 * perHour * hours * days,
            AblyHoursMonthly: +(6000000 / (2 * perHour)).toFixed(1),
            fitsAblyConnections: students + 1 <= 500,
        };
    };
    console.log({ checksPerMinute: checks, hours, days, drawing });
    console.table([10, 30, 50, 100, 200, 250, 500].map(estimate));
    for (const budget of [80000, 100000]) {
        let n = 0;
        while (estimate(n + 1).CFdaily <= budget) n++;
        console.log('Cloudflare request budget', budget, 'students from requests alone', n);
    }
}
