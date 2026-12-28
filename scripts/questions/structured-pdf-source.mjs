import { createHash } from 'node:crypto';
import { getDocument } from 'pdfjs-dist/legacy/build/pdf.mjs';
import { transcribeMath } from './structured-maths.mjs';
import { cleanInstructions, joinPdfText, questionRegions, textLines, withoutPageFooter } from './pdf-question-core.mjs';
import { drawingBounds, diagramRegions, extractDiagramRegion, renderPdfCrops } from './diagram-extraction.mjs';
import { questionFingerprint } from './lesson-question-bank.mjs';
import { worksheetRegions } from './worksheet-regions.mjs';
import { recoverMathWorksheet, recoverVariationWorksheet, recoverLabelledMathCropWorksheet, recoverPercentageWorksheet } from './math-worksheet-recovery.mjs';
import { recoverPracticeText, recoverAccountingQuestion, recoverElementaryMathText } from './practice-text-recovery.mjs';

export const QUESTIONS_PER_PDF = 5;

export function skippedPageEvidence(pdfItems, height, pageNumber) {
    const rawText = textLines(pdfItems, height).map(row => joinPdfText(row.items)).join('\n');
    const hasMarkers = /(?:^|\n)(?:Question\s*)?(?:\d{1,2}[.)]|\([a-zivx]+\)|[a-z]\))\s*/i.test(rawText);
    const auditHint = hasMarkers ? 'question_markers_found' : /exercise/i.test(rawText) ? 'exercise_heading_found'
        : /example|solution|revision/i.test(rawText) ? 'examples_or_revision'
        : !rawText.trim() ? 'no_readable_text' : pageNumber === 1 && /name|grade|website/i.test(rawText) && rawText.length < 400 ? 'possible_cover' : 'inspection_required';
    return { audit_hint: auditHint, raw_text: rawText.slice(0, 3000) };
}

export async function extractPdfSource(source, bytes, sha256, { root, maxQuestions = null } = {}) {
    const questions = [], rejected = [], skippedPages = [];
    const fingerprints = new Set();
    let diagramInstructions = '';
    let continuation = null;
    const worksheetContext = {};
    const mathSubject = /^(?:mathematics|maths|add maths|additional maths|additional mathematics|pure maths|pure mathematics)$/i.test(source.subject?.trim() || '');
    function add(candidate) {
        if (maxQuestions !== null) {
            const fingerprint = questionFingerprint(candidate);
            if (fingerprints.has(fingerprint)) return false;
            fingerprints.add(fingerprint);
        }
        questions.push(candidate);
        return questions.length === maxQuestions;
    }
    const document = await getDocument({ data: new Uint8Array(bytes), useSystemFonts: true }).promise;
    try {
        pages: for (let pageNumber = 1; pageNumber <= document.numPages; pageNumber++) {
            const page = await document.getPage(pageNumber);
            const viewport = page.getViewport({ scale: 1 });
            const regions = mathSubject && root ? worksheetRegions(sha256, pageNumber, viewport.width, viewport.height) : [];
            if (regions.length) {
                for (const { crop, ...item } of regions) {
                    const id = createHash('sha256').update(`${sha256}:${pageNumber}:region:${item.label}`).digest('hex').slice(0, 24);
                    try {
                        const diagrams = await renderPdfCrops(root, bytes, pageNumber, [crop]);
                        if (add({ ...item, diagrams, id, grade_id: source.grade_id, subject_id: source.subject_id,
                            topic: source.topic, lesson_id: source.lesson_id, page: pageNumber, source_sha256: sha256,
                            status: 'structured_unverified' })) break pages;
                    } catch {
                        rejected.push({ id, lesson_id: source.lesson_id, page: pageNumber, label: item.label,
                            reason: 'worksheet_crop_failed', rect: crop });
                    }
                }
                continuation = null;
                diagramInstructions = '';
                continue;
            }
            const pdfItems = withoutPageFooter((await page.getTextContent()).items, viewport.width, viewport.height, pageNumber);
            const elementary = mathSubject ? recoverElementaryMathText(pdfItems, viewport.height, source.topic) : [];
            if (elementary.length) {
                for (const item of elementary) {
                    const id = createHash('sha256').update(`${sha256}:${pageNumber}:elementary:${item.label}`).digest('hex').slice(0, 24);
                    if (add({ ...item, id, grade_id: source.grade_id, subject_id: source.subject_id, topic: source.topic,
                        lesson_id: source.lesson_id, page: pageNumber, source_sha256: sha256, status: 'structured_unverified' })) break pages;
                }
                continue;
            }
            if ((mathSubject && /\b(?:indices|inequalit(?:y|ies))\b/i.test(source.topic))
                || (/^(?:accounts|accounting)$/i.test(source.subject || '') && /trial balance|cash book|income statement|financial position|adjustments/i.test(source.topic))) {
                const recovered = mathSubject ? recoverLabelledMathCropWorksheet(pdfItems, viewport.width, viewport.height, source.topic, worksheetContext)
                    : recoverAccountingQuestion(pdfItems, viewport.height, source.topic);
                if (recovered.length) {
                    for (const [index, item] of recovered.entries()) {
                        const { crop, ...content } = item;
                        try {
                            const diagrams = await renderPdfCrops(root, bytes, pageNumber, [crop]);
                            const id = createHash('sha256').update(`${sha256}:${pageNumber}:labelled-math:${index}`).digest('hex').slice(0, 24);
                            if (add({ ...content, id, grade_id: source.grade_id, subject_id: source.subject_id, topic: source.topic,
                                lesson_id: source.lesson_id, page: pageNumber, source_sha256: sha256, status: 'structured_unverified', diagrams })) break pages;
                        } catch {
                            // The regular extractor can still attempt the original page.
                        }
                    }
                    if (questions.some(question => question.page === pageNumber)) continue;
                }
            }
            if (mathSubject && /\b(?:variations?|percentage)\b/i.test(source.topic)) {
                const recovered = /\bvariations?\b/i.test(source.topic) ? recoverVariationWorksheet(pdfItems, viewport.height, worksheetContext)
                    : recoverPercentageWorksheet(pdfItems, viewport.width, viewport.height);
                if (recovered.length) {
                    for (const [index, content] of recovered.entries()) {
                        const id = createHash('sha256').update(`${sha256}:${pageNumber}:recovered-text:${index}`).digest('hex').slice(0, 24);
                        if (add({ ...content, id, grade_id: source.grade_id, subject_id: source.subject_id, topic: source.topic,
                            lesson_id: source.lesson_id, page: pageNumber, source_sha256: sha256, status: 'structured_unverified' })) break pages;
                    }
                    continue;
                }
            }
            const items = pdfItems.filter(i => i.str?.trim()).map(i => ({ text: i.str, x: i.transform[4], y: viewport.height - i.transform[5], width: i.width, height: i.height }));
            const pageText = pdfItems.map(i => i.str || '').join(' ');
            const graphics = drawingBounds(await page.getOperatorList(), viewport);
            const diagramPage = /pythagoras|diagram|triangle|shape|graph|sketch|rectangle|ladder|figure|circle|polygon|geometry|trigonometry|similarity/i.test(`${source.topic} ${pageText}`)
                || graphics.some(g => g.y > 70 && g.y + g.height < viewport.height - 40);
            const result = diagramPage ? diagramRegions(pdfItems, viewport.width, viewport.height, diagramInstructions) : questionRegions(pdfItems, viewport.width, viewport.height, continuation);
            continuation = diagramPage ? null : result.continuation || null;
            diagramInstructions = diagramPage && result.regions.length ? result.instructions : '';
            const before = questions.length;
            for (const [index, region] of result.regions.entries()) {
                const id = createHash('sha256').update(`${sha256}:${pageNumber}:${index}`).digest('hex').slice(0, 24);
                try {
                    const instructions = diagramPage ? result.instructions : cleanInstructions(region.contextText) || (source.topic.includes('BODMAS') ? 'Evaluate the following:' : '');
                    const common = { id, grade_id: source.grade_id, subject_id: source.subject_id, topic: source.topic, lesson_id: source.lesson_id, page: pageNumber, label: region.label, source_sha256: sha256, instructions, status: 'structured_unverified' };
                    let candidate;
                    if (diagramPage) {
                        candidate = { ...common, ...await extractDiagramRegion({root,bytes,page:pageNumber,region,graphics,items:pdfItems,instructions,width:viewport.width,height:viewport.height,
                            preservePrompt: /trigonometry|similarity/i.test(source.topic)}) };
                    } else if (region.questionText) {
                        candidate = { ...common, text: region.questionText };
                    } else {
                        const rect = region.rect;
                        const body = items.filter(i => i.x >= rect.x - 1 && i.x + i.width <= rect.x + rect.width + 2 && i.y >= rect.y && i.y <= rect.y + rect.height);
                        if (result.continued && /\b(and|or)\b/i.test(joinPdfText([...body].sort((a, b) => a.y - b.y || a.x - b.x)))) throw new Error('unsupported_list_maths');
                        candidate = { ...common, math: transcribeMath(body, region.label) };
                    }
                    if (add(candidate)) break pages;
                } catch (error) {
                    const rect = region.rect;
                    const rawText = textLines(pdfItems, viewport.height).map(row => joinPdfText(row.items.filter(item => item.x >= rect.x - 1 && item.x <= rect.x + rect.width && row.y >= rect.y && row.y <= rect.y + rect.height))).filter(Boolean).join('\n');
                    rejected.push({ id, lesson_id: source.lesson_id, page: pageNumber, label: region.label, reason: error.message, rect, raw_text: rawText.slice(0, 3000) });
                }
            }
            if (questions.length === before) {
                const recovered = (mathSubject ? recoverMathWorksheet(pdfItems, viewport.width, viewport.height, source.topic, worksheetContext) : [])
                    .concat(recoverPracticeText(pdfItems, viewport.height, source.subject, source.topic));
                for (const [index, item] of recovered.entries()) {
                    try {
                        const { crop, ...content } = item;
                        const id = createHash('sha256').update(`${sha256}:${pageNumber}:recovered:${index}`).digest('hex').slice(0, 24);
                        const diagrams = crop ? await renderPdfCrops(root, bytes, pageNumber, [crop]) : null;
                        if (add({ ...content, id, grade_id: source.grade_id, subject_id: source.subject_id, topic: source.topic,
                            lesson_id: source.lesson_id, page: pageNumber, source_sha256: sha256, status: 'structured_unverified', ...(diagrams ? { diagrams } : {}) })) break pages;
                    } catch {
                        // Leave inaccessible renders in the existing recovery report.
                    }
                }
            } else {
                // A regular extracted page ends any fallback-only worksheet continuation.
                delete worksheetContext.surdsLastLabel;
                delete worksheetContext.standardForm;
                delete worksheetContext.binomial;
            }
            if (!result.regions.length && questions.length === before) skippedPages.push({
                lesson_id: source.lesson_id, page: pageNumber, reason: result.reason, ...skippedPageEvidence(pdfItems, viewport.height, pageNumber),
            });
        }
    } finally { await document.destroy(); }
    const complete = questions.length === maxQuestions;
    return { questions, rejected: complete ? [] : rejected, skipped_pages: complete ? [] : skippedPages };
}
