import assert from 'node:assert/strict';
import { WORKSPACE_THEMES, safeTheme, workspaceContentTheme } from '../../resources/js/lib/workspaceAppearance.js';

assert.equal(WORKSPACE_THEMES.length, 4);
for (const { id } of WORKSPACE_THEMES) {
    assert.equal(safeTheme(id), id);
    for (const page of ['Home', 'Projects', 'WorkspaceAppearance']) {
        assert.equal(workspaceContentTheme(page, id), id);
    }
    for (const page of ['IrlixResearch', 'IrlixSales', 'SalesHub', 'VacancySource', 'AdminUsers',
        'KommersantRanking', 'PushkinFairytales', 'ReadingDiary', 'BmpToMip', 'CioPresentations',
        'UnknownModule', undefined]) {
        assert.equal(workspaceContentTheme(page, id), 'original');
    }
}
assert.equal(safeTheme(null), 'original');
assert.equal(safeTheme('unknown'), 'original');
console.log('Workspace appearance: allowlist and module isolation OK');
