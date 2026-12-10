// Browser-only file gate shared by preview and repair: one rule for both paths.
export const MAX_RESEARCH_JSON_BYTES = 256 * 1024;

export function isResearchJsonFile(file) {
    return Boolean(file
        && typeof file.name === 'string'
        && /\.json$/i.test(file.name)
        && Number.isFinite(file.size)
        && file.size > 0
        && file.size <= MAX_RESEARCH_JSON_BYTES);
}


// Accept only raw JSON or one complete Markdown code fence, never extract a
// guessed object from prose. Leave JSON semantics to the shared server validator.
export function researchJsonFromPaste(raw) {
    if (typeof raw !== 'string') throw new Error('Вставь текст JSON.');
    if (new TextEncoder().encode(raw).byteLength > MAX_RESEARCH_JSON_BYTES + 32) {
        throw new Error('JSON превышает 256 КБ.');
    }
    let json = raw.trim();
    const fence = json.match(/^```(?:json)?[ \t]*\r?\n([\s\S]*?)\r?\n```$/i);
    if (fence) json = fence[1].trim();
    if (!json) throw new Error('Вставь полный JSON из ответа ChatGPT.');
    if (new TextEncoder().encode(json).byteLength > MAX_RESEARCH_JSON_BYTES) {
        throw new Error('JSON превышает 256 КБ.');
    }
    let parsed;
    try {
        parsed = JSON.parse(json);
    } catch {
        throw new Error('Не удалось прочитать JSON. Скопируй один полный блок без пояснений и проверь, что ответ не обрезан.');
    }
    if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
        throw new Error('Нужен один JSON-объект исследования, а не список или текст.');
    }
    // Preserve original bytes inside the object, including exact numeric values.
    return json;
}
