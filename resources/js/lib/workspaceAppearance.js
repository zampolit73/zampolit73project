export const WORKSPACE_THEMES = [
    { id: 'corporate-light', name: 'Corporate Light', description: 'Светлый деловой интерфейс' },
    { id: 'executive-navy', name: 'Executive Navy', description: 'Тёмно-синяя навигация, светлая рабочая область' },
    { id: 'executive-dark', name: 'Executive Dark', description: 'Тёмное рабочее пространство' },
    { id: 'original', name: 'Original Zampolit', description: 'Исходный авторский стиль' },
    { id: 'new-year', name: 'New Year', description: 'Зимний деловой стиль с золотыми акцентами' },
];

export function safeTheme(value) {
    return WORKSPACE_THEMES.some(theme => theme.id === value) ? value : 'original';
}

// Deny-by-default: module interiors keep their original CSS until explicitly
// adapted and tested. Only shared navigation is themed across the site.
export function workspaceContentTheme(component, theme) {
    return ['Home', 'Projects', 'WorkspaceAppearance', 'IrlixResearch',
        'SalesHub/Leads', 'SalesHub/Companies', 'SalesHub/Analytics', 'SalesHub/Import', 'SalesHub/Access', 'VacancySource', 'KommersantRanking',
        'CioPresentations', 'IrlixSales', 'AdminUsers', 'AdminTelegramReader'].includes(component)
        ? safeTheme(theme) : 'original';
}
