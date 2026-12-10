export const appLinks = [
    { href: '/', label: 'Главная', number: '0', guest: true, auth: true },
    { href: '/projects', label: 'Проекты', number: '1', auth: true },
    { href: '/admin/appearance', label: 'Оформление', number: '9', auth: true, roles: ['admin'] },
    { href: '/admin/users', label: 'Пользователи', number: '2', auth: true, roles: ['admin'] },
    { href: '/admin/telegram-reader', label: 'Telegram Reader', number: '3', auth: true, roles: ['admin'] },
    { href: '/stas', label: 'Стас', number: '4', auth: true, roles: ['admin'] },
    { href: '/design-system', label: 'Дизайн-система', number: '5', auth: true, roles: ['admin'] },
    { href: '/tests', label: 'Tests', number: '6', auth: true, roles: ['admin'] },
    { href: '/projects/irlix-sales', label: 'IRLIX Sales', number: '7', auth: true, roles: ['admin'] },
    { href: '/projects/irlix-sales/research', label: 'AI Исследования', number: '8', auth: true },
    { href: '/login', label: 'Войти', number: '→', guest: true },
];
