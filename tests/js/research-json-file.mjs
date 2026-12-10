import assert from 'node:assert/strict';
import { isResearchJsonFile, MAX_RESEARCH_JSON_BYTES, researchJsonFromPaste } from '../../resources/js/lib/researchJsonFile.js';

// Regression: the repair path once accidentally used /\\.json$/ which rejected
// every normal .json file, even though the preview accepted it.
assert.equal(isResearchJsonFile({ name: 'inn-7715641372.json', size: 6201 }), true);
assert.equal(isResearchJsonFile({ name: 'inn-9727130961.JSON', size: 9120 }), true);
assert.equal(isResearchJsonFile({ name: 'inn-7715641372.json', size: MAX_RESEARCH_JSON_BYTES }), true);
assert.equal(isResearchJsonFile({ name: 'inn-7715641372.json', size: MAX_RESEARCH_JSON_BYTES + 1 }), false);
assert.equal(isResearchJsonFile({ name: 'inn-7715641372.json', size: 0 }), false);
assert.equal(isResearchJsonFile({ name: 'inn-7715641372.json.txt', size: 109 }), false);
assert.equal(isResearchJsonFile({ name: 'inn-7715641372\\xjson', size: 109 }), false);
assert.equal(isResearchJsonFile(null), false);
console.log('Research JSON filename and file-size validation: OK');

const raw = '{"schema_version":1,"company":{"name":"Тест"},"n":12345678901234567890}';
assert.equal(researchJsonFromPaste(raw), raw);
assert.equal(researchJsonFromPaste('  '+raw+'  '), raw);
assert.equal(researchJsonFromPaste('\uFEFF'+raw), raw);
assert.equal(researchJsonFromPaste('```json\n'+raw+'\n```'), raw);
assert.equal(researchJsonFromPaste('```JSON\r\n'+raw+'\r\n```'), raw);
assert.equal(researchJsonFromPaste('```\n'+raw+'\n```'), raw);
for (const invalid of ['', 'null', '[]', '"text"', '{', 'Вот JSON: '+raw, raw+'\n'+raw, '```json\n'+raw]) {
    assert.throws(() => researchJsonFromPaste(invalid));
}
const large = '{"a":"'+'я'.repeat(MAX_RESEARCH_JSON_BYTES / 2)+'"}';
assert.throws(() => researchJsonFromPaste(large), /256/);
const exact = '{"a":"'+'a'.repeat(MAX_RESEARCH_JSON_BYTES - 8)+'"}';
assert.equal(new TextEncoder().encode(exact).length, MAX_RESEARCH_JSON_BYTES);
assert.equal(researchJsonFromPaste(exact), exact);
console.log('Research JSON pasted text validation: OK');
