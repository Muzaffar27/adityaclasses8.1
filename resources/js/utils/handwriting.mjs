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

// Version 4 coordinates count original page widths and heights from the same origin.
export const workingLimits = [64, 256];

export function workingExtent(page, lastY = 0) {
    let right = 1;
    let bottom = Math.max(1, lastY);
    for (const stroke of page.strokes) {
        for (const [x, y] of stroke) {
            right = Math.max(right, x);
            bottom = Math.max(bottom, y);
        }
    }
    for (const block of page.blocks) {
        right = Math.max(right, block.x > 1 ? block.x + 1 : block.x);
        bottom = Math.max(bottom, block.y > 1 ? block.y + .25 : block.y);
    }
    return [right, bottom].map((value, axis) => Math.min(workingLimits[axis], Math.ceil(value)));
}

export function growWorkingExtent(units, axis, remaining, viewport) {
    return remaining <= viewport / 5 ? Math.min(workingLimits[axis], units + 1) : units;
}
