// Clip pen segments against the eraser circle, retaining each untouched fragment.
export function eraseInk(strokes, point, width, height, radius = 12) {
    const pixel = ([x, y]) => [x * width, y * height];
    const [px, py] = pixel(point);
    const outside = p => {
        const [x, y] = pixel(p);
        return Math.hypot(x - px, y - py) >= radius;
    };
    const interpolate = (a, b, t) => a.map((v, i) =>
        Math.round((v + (b[i] - v) * t) * 10000) / 10000);
    return strokes.flatMap(stroke => {
        if (stroke.length === 1) return outside(stroke[0]) ? [stroke] : [];
        const fragments = [];
        let current = outside(stroke[0]) ? [stroke[0]] : [];
        const finish = () => {
            if (current.length) fragments.push(current);
            current = [];
        };
        for (let i = 1; i < stroke.length; i++) {
            const a = stroke[i - 1], b = stroke[i];
            const [ax, ay] = pixel(a), [bx, by] = pixel(b);
            const dx = bx - ax, dy = by - ay;
            const lengthSquared = dx * dx + dy * dy;
            const x = ax - px, y = ay - py;
            const projection = x * dx + y * dy;
            const discriminant = projection * projection - lengthSquared * (x * x + y * y - radius * radius);
            if (lengthSquared === 0 || discriminant <= 0) {
                if (outside(b)) current.push(b);
                else finish();
                continue;
            }
            const root = Math.sqrt(discriminant);
            const enter = Math.max(0, (-projection - root) / lengthSquared);
            const exit = Math.min(1, (-projection + root) / lengthSquared);
            if (exit <= enter) {
                if (outside(b)) current.push(b);
                else finish();
                continue;
            }
            if (enter > 0) current.push(interpolate(a, b, enter));
            finish();
            if (exit < 1) current = [interpolate(a, b, exit), b];
        }
        finish();
        return fragments;
    });
}

// Reserve space for the sticky writing toolbar and the docked keyboard.
export function scrollArrowPositions(height, toolbar) {
    const size = 44;
    const gap = 8;
    const last = height - size - 4;
    const ranges = toolbar && toolbar.bottom > 0 && toolbar.top < height
        ? [[4, Math.min(last, toolbar.top - size - gap)], [Math.max(4, toolbar.bottom + gap), last]]
        : [[4, last]];
    const usable = ranges.filter(([start, end]) => end >= start);
    if (!usable.length) return null;

    const nearest = (target, minimum, maximum) => {
        const candidates = usable.map(([start, end]) => [Math.max(start, minimum), Math.min(end, maximum)])
            .filter(([start, end]) => end >= start)
            .map(([start, end]) => Math.max(start, Math.min(end, target)));
        return candidates.sort((a, b) => Math.abs(a - target) - Math.abs(b - target))[0];
    };
    const preferredUp = Math.max(68, height * .22 - size / 2);
    const preferredDown = height * .78 - size / 2;
    const up = nearest(preferredUp, 4, usable.at(-1)[1] - size - gap);
    if (up === undefined) {
        const top = nearest(preferredDown, 4, last);
        return { up: top, down: top, sideBySide: true };
    }
    return { up, down: nearest(preferredDown, up + size + gap, last), sideBySide: false };
}
