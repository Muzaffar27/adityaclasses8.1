import gradeBands from '../../../config/topic-grade-bands.json' with { type: 'json' }

// Keep only rotation keys in this tab. Never persist lesson titles or grades.
export function draw(keys, key) {
    if (!keys.length) return null
    let previous, used = []
    try {
        const state = JSON.parse(sessionStorage.getItem(key))
        previous = state?.previous
        if (Array.isArray(state?.used)) used = state.used.filter(id => keys.includes(id))
    } catch { /* Storage may be disabled. */ }
    if (used.length === keys.length) used = []
    let remaining = keys.filter(id => !used.includes(id))
    if (remaining.length > 1) remaining = remaining.filter(id => id !== previous)
    const choice = remaining[Math.floor(Math.random() * remaining.length)]
    try {
        sessionStorage.setItem(key, JSON.stringify({ previous: choice, used: [...used, choice] }))
    } catch { /* A random choice still works without storage. */ }
    return choice
}

function gradeLevel(percent) {
    return gradeBands.findIndex(band => Math.round(percent) >= band.minimum)
}

function topicResults(courses) {
    return courses.flatMap(course => course.topics.flatMap(topic => {
        const results = (topic.recent ?? []).filter(item =>
            item.total > 0 && item.correct >= 0 && item.correct <= item.total).slice(-5)
        if (!results.length) return []
        const points = results.map((item, i) => {
            const percent = 100 * item.correct / item.total
            const level = gradeLevel(percent)
            return {
                percent, level, grade: gradeBands[level].grade,
                x: i * 100 / Math.max(1, results.length - 1),
                y: level * 100 / (gradeBands.length - 1),
            }
        })
        const latest = points.at(-1)
        const previous = points.at(-2)
        return [{ subject: course.subject, name: topic.topic, points, latest, previous,
            change: previous ? previous.level - latest.level : 0,
            submitted: results.at(-1).submitted_at }]
    }))
}

// Build only summaries supported by the signed-in account's dashboard data.
export function homeCards(data) {
    const cards = {}
    const stats = data.stats ?? {}
    const lesson = data.continue_learning
    if (lesson) {
        cards.lesson = lesson
        const remaining = lesson.duration_seconds - lesson.position_seconds
        if (remaining > 0) cards.remaining = { ...lesson, remaining }
    }
    if (stats.available_lessons > 0) cards.lessons = { count: stats.available_lessons }
    if (stats.tests_attempted > 0) cards.submitted = { count: stats.tests_attempted }
    if (Number.isFinite(stats.average_score)) cards.average = { score: stats.average_score }
    const pdf = data.recent_activity?.find(item => item.resource_type?.startsWith('pdf_'))
    if (pdf) cards.pdf = pdf

    const topics = topicResults(data.topic_performance ?? [])
    if (!topics.length) return cards
    const history = topics.filter(topic => topic.points.length >= 2)
    if (history.length) cards.grades = history
    const improved = history.filter(topic => topic.change > 0).sort((a, b) => b.change - a.change)
    if (improved.length) cards.improved = improved[0]
    const drops = history.filter(topic => topic.change < 0).sort((a, b) => b.submitted.localeCompare(a.submitted))
    if (drops.length) cards.drop = drops[0]
    const consistent = history.find(topic => topic.points.length >= 3 &&
        topic.points.slice(-3).every(point => point.grade === topic.latest.grade))
    if (consistent) cards.consistent = consistent

    const ranked = [...topics].sort((a, b) => b.latest.percent - a.latest.percent)
    cards.best = ranked[0]
    if (ranked.length >= 3) cards.podium = { topics: ranked.slice(0, 3) }
    if (ranked.at(-1).latest.level > 0) cards.review = ranked.at(-1)

    // Match the dashboard's subject grade: equal weight for each latest topic result.
    const groups = new Map()
    for (const topic of topics) {
        if (!groups.has(topic.subject)) groups.set(topic.subject, [])
        groups.get(topic.subject).push(topic.latest.percent)
    }
    if (groups.size >= 2) {
        const rows = Array.from(groups, ([name, scores]) => {
            const percent = scores.reduce((sum, n) => sum + n, 0) / scores.length
            return { name, percent, grade: gradeBands[gradeLevel(percent)].grade }
        })
        cards.subjects = { rows: rows.sort((a, b) => b.percent - a.percent).slice(0, 3) }
    }
    return cards
}
