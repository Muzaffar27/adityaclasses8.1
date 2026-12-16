import test from 'node:test'
import assert from 'node:assert/strict'
import { draw, homeCards } from '../../resources/js/utils/homeCard.mjs'

test('cycles through all options without repeating across cycle boundaries', () => {
    const store = new Map()
    globalThis.sessionStorage = { getItem: key => store.get(key), setItem: (key, value) => store.set(key, value) }
    const keys = ['lesson', 'grades', 'test']
    let previous
    for (let cycle = 0; cycle < 20; cycle++) {
        const results = keys.map(() => draw(keys, 'card'))
        assert.notEqual(results[0], previous)
        assert.deepEqual(new Set(results), new Set(keys))
        previous = results.at(-1)
    }
    assert.equal(draw(['lesson'], 'card'), 'lesson')
    assert.equal(draw([], 'card'), null)
    delete globalThis.sessionStorage
    assert.equal(draw(['grades'], 'card'), 'grades')
})

test('only graphs topics with at least two valid results, using the last five grades', () => {
    const result = correct => ({ correct, total: 10 })
    const series = homeCards({ topic_performance: [{ subject: 'Maths', topics: [
        { topic: 'One', recent: [result(5), { correct: 0, total: 0 }] },
        { topic: 'Two', recent: [result(6), result(7)] },
        { topic: 'Many', recent: [0, 4, 5, 6, 8, 10].map(result) },
    ] }] }).grades
    assert.deepEqual(series.map(item => item.name), ['Two', 'Many'])
    assert.deepEqual(series[0].points.map(p => p.grade), ['C', 'B'])
    assert.deepEqual(series[1].points.map(p => p.grade), ['E', 'D', 'C', 'A', 'A+'])
})

test('all twelve additional cards are backed by relevant dashboard data', () => {
    const topic = (name, scores) => ({ topic: name, recent: scores.map((correct, i) =>
        ({ correct, total: 10, submitted_at: '2026-12-0' + (i + 1) })) })
    const cards = homeCards({
        stats: { tests_attempted: 4, average_score: 75, available_lessons: 15 },
        recent_activity: [{ resource_type: 'lesson' }, { resource_type: 'pdf_question', title: 'Worksheet' }],
        continue_learning: { duration_seconds: 1500, position_seconds: 960 },
        topic_performance: [
            { subject: 'Maths', topics: [topic('Fractions', [4, 9]), topic('Decimals', [9, 5])] },
            { subject: 'Science', topics: [topic('Light', [7, 7, 7]), topic('Sound', [5, 6])] },
        ],
    })
    assert.equal(Object.keys(cards).length, 14) // Next-test status is loaded separately.
    assert.equal(cards.best.name, 'Fractions')
    assert.equal(cards.improved.change, 5)
    assert.equal(cards.review.name, 'Decimals')
    assert.equal(cards.drop.name, 'Decimals')
    assert.equal(cards.consistent.name, 'Light')
    assert.deepEqual(cards.podium.topics.map(t => t.name), ['Fractions', 'Light', 'Sound'])
    assert.deepEqual(cards.subjects.rows.map(row => row.grade), ['B', 'C'])
    assert.equal(cards.lessons.count, 15)
    assert.equal(cards.submitted.count, 4)
    assert.equal(cards.average.score, 75)
    assert.equal(cards.pdf.title, 'Worksheet')
    assert.equal(cards.remaining.remaining, 540)
})

test('new accounts, unmarked submissions and short histories skip unsupported designs', () => {
    assert.deepEqual(homeCards({}), {})
    assert.deepEqual(homeCards({ stats: { tests_attempted: 1, average_score: null } }), { submitted: { count: 1 } })
    const cards = homeCards({ stats: { average_score: 0 }, topic_performance: [
        { subject: 'Maths', topics: [{ topic: 'Ratio', recent: [{ correct: 10, total: 10 }] }] },
    ] })
    assert.deepEqual(Object.keys(cards), ['average', 'best'])
})
