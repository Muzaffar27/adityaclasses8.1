// Inspected worksheet regions in a 330 x 470 reference frame. Pin the PDF
// bytes so a replacement cannot inherit stale cuts, labels or instructions.
// Each region is [label, top, bottom, left?, right?]. Keep all subparts.
const logarithms = {
    prompt: 'Solve for x.',
    pages: { 2: [['1(a)', 70, 95, 35, 156], ['1(b)', 194, 220, 35, 156],
        ['1(c)', 324, 349, 35, 156], ['1(d)', 69, 95, 168, 305], ['1(e)', 194, 220, 168, 305],
        ['1(f)', 324, 349, 168, 305]] },
};
const worksheets = new Map([
    ['89bce777125a1671c85393ef7d418147b9498470a216f66bdde8d9537ac983c6', logarithms],
    // Arithmetic progression. The original scans include dotted working lines.
    ['cb532ea5567eb572f177346d95223e717a02cdc2455b2e2ac67ed60839e934f7', { pages: {
        2: [['1', 48, 91], ['2', 235, 280]], 3: [['3', 36, 80]],
        5: [['6', 36, 88]], 6: [['7', 34, 80]],
    } }],
    // Leave the conflicting exercises on pages 3–5 for tutor clarification.
    ['ceee6f43c03cd854bc46eb64e727e23ae99c49a5ebdd15d41d7884c68ef0d79a', { pages: {
        2: [['1(a)', 33, 86]], 6: [['5', 33, 230]], 7: [['6', 32, 336]],
    } }],
    // Geometric progression.
    ['c9f884539216693a8c9e6fe7c928db8ad5b756550b0e118281c55c963f89e2c7', { pages: {
        2: [['1', 49, 99]], 3: [['2', 35, 80]], 4: [['3', 35, 80]],
        5: [['4', 35, 80]], 6: [['5', 35, 80]],
    } }],
    // Functions. The definitions at the top of each question apply to all parts.
    ['b13df6776224b13399ce14bdebfcb15d2f81745bbc7e6cd2eb3f265bbd963c2c', { pages: {
        2: [['1', 37, 225], ['2', 236, 440]], 3: [['3', 35, 291], ['4', 324, 436]],
        4: [['5', 33, 439]],
    } }],
    ['573fe46373626ccc9456eaf2877ddba04a83636fedfb5e32c480ade33ca1a500', {
        prompt: 'Prove the identity.',
        pages: { 2: [['1', 53, 88]], 3: [['2', 35, 63]], 4: [['3', 34, 69]],
            5: [['4', 35, 62]], 6: [['5', 35, 75]] },
    }],
    ['cc4bd2f4853b835b643d751d4328cb2217b24396a435ced98fbe94d87db2ea59', {
        prompt: 'Solve the equation for all angles x in the interval 0° < x < 360°.',
        pages: { 2: [['1(a)', 55, 79], ['1(b)', 174, 201], ['1(c)', 296, 325]],
            3: [['1(d)', 34, 62], ['1(e)', 164, 194], ['1(f)', 292, 320]] },
    }],
]);

export function worksheetRegions(sha256, page, width, height) {
    const sheet = worksheets.get(sha256);
    const regions = sheet?.pages[page] ?? [];
    return regions.map(([label, top, bottom, left = 22, right = 325]) => ({
        label, instructions: sheet.prompt ?? '', text: 'Answer the attached question.',
        crop: { x: width * left / 330, y: height * top / 470,
            width: width * (right - left) / 330, height: height * (bottom - top) / 470 },
    }));
}
