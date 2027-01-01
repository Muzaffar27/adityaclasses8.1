export const factBackgroundThemes = {
    space: 'Space',
    ocean: 'Oceans',
    animals: 'Animals',
    insects: 'Insects',
    plants: 'Plants',
    body: 'Human body',
    senses: 'Senses',
    weather: 'Weather',
    earth: 'Planet Earth',
    food: 'Food',
    inventions: 'Inventions',
    technology: 'Technology',
    geography: 'Geography',
    history: 'Ancient history',
    transport: 'Transportation',
    art: 'Art',
    music: 'Music',
    language: 'Languages',
    materials: 'Materials',
    time: 'Time and calendars',
    environment: 'Environment',
    mauritius: 'Mauritius',
    culture: 'Culture',
    sports: 'Sports',
    general: 'General discovery',
    number: 'Numbers, fractions & percentages',
    algebra: 'Algebra & functions',
    geometry: 'Geometry & patterns',
    probability: 'Probability',
    statistics: 'Statistics & data',
    accounts: 'Accounts & finance',
    mechanics: 'Mechanics & science',
};

const mauritiusDateTime = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Indian/Mauritius',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    hourCycle: 'h23',
});

export function mauritiusFactSlot(date = new Date()) {
    const parts = Object.fromEntries(mauritiusDateTime.formatToParts(date).map(part => [part.type, part.value]));
    const day = Math.floor(Date.UTC(Number(parts.year), Number(parts.month) - 1, Number(parts.day)) / 86400000);
    const hour = Number(parts.hour);
    return day * 3 + (hour < 6 ? -1 : Math.floor((hour - 6) / 6));
}

export function factBackgroundSeed(value) {
    let hash = 2166136261;
    for (const character of String(value)) {
        hash = Math.imul(hash ^ character.charCodeAt(0), 16777619);
    }
    return hash >>> 0;
}

export function chooseFactBackground(backgrounds, theme, seed) {
    const matching = backgrounds.filter(background => background.theme === theme);
    const pool = matching.length ? matching : backgrounds.filter(background => background.theme === 'general');
    if (!pool.length) return null;

    // Use a stable shuffled sequence; the caller supplies the daily or preview seed.
    const shuffled = [...pool].sort((a, b) =>
        factBackgroundSeed(a.name) - factBackgroundSeed(b.name) || a.name.localeCompare(b.name));
    return shuffled[seed % shuffled.length];
}

export function imageFactTheme(name) {
    const themes = {
        'daily-fact-discount.jpg': 'number',
        'daily-fact-fractions.jpg': 'number',
        'daily-fact-probability.jpg': 'probability',
        'daily-fact-triangle.jpg': 'geometry',
        'daily-fact-profit.jpg': 'accounts',
        'daily-fact-compound-interest.jpg': 'accounts',
        'daily-fact-honeycomb.jpg': 'geometry',
        'daily-fact-prism.jpg': 'mechanics',
    };
    return themes[name] || 'general';
}
