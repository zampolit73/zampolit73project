import assert from 'node:assert/strict';
import { WORKSPACE_THEMES, safeTheme, workspaceContentTheme } from '../../resources/js/lib/workspaceAppearance.js';

assert.equal(WORKSPACE_THEMES.length, 4);
for (const { id } of WORKSPACE_THEMES) {
    assert.equal(safeTheme(id), id);
    for (const page of ['Home', 'Projects', 'WorkspaceAppearance', 'IrlixResearch',
        'SalesHub/Leads', 'SalesHub/Companies', 'SalesHub/Analytics', 'SalesHub/Import', 'SalesHub/Access', 'VacancySource', 'KommersantRanking']) {
        assert.equal(workspaceContentTheme(page, id), id);
    }
    for (const page of ['IrlixSales', 'SalesHub', 'AdminUsers',
        'PushkinFairytales', 'ReadingDiary', 'BmpToMip', 'CioPresentations',
        'SalesHub/Unknown', 'UnknownModule', undefined]) {
        assert.equal(workspaceContentTheme(page, id), 'original');
    }
}
assert.equal(safeTheme(null), 'original');
assert.equal(safeTheme('unknown'), 'original');
console.log('Workspace appearance: allowlist and module isolation OK');
