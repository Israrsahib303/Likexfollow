<?php
function lfAdminGroups(): array {
    return [
    [
        'label' => 'Dashboard', // Everyone sees Dashboard
        'link' => 'index.php',
        'icon' => 'fa-home',
        'color' => '#6366f1', 
        'children' => []
    ],
    [
        'label' => 'SMM Panel',
        'link' => '#',
        'icon' => 'fa-rocket',
        'color' => '#ec4899', 
        'children' => [
            ['label' => 'Dashboard', 'link' => 'smm_dashboard.php', 'icon' => 'fa-tachometer-alt'],
            ['label' => 'Orders', 'link' => 'smm_orders.php', 'icon' => 'fa-shopping-cart'],
            ['label' => 'Refill Manager', 'link' => 'refill_manager.php', 'icon' => 'fa-arrows-rotate'], // <-- NEW REFILL MENU ADDED HERE
            ['label' => 'Services', 'link' => 'smm_services.php', 'icon' => 'fa-list'],
            ['label' => 'Categories', 'link' => 'smm_categories.php', 'icon' => 'fa-tags'],
            ['label' => 'Providers', 'link' => 'providers.php', 'icon' => 'fa-server'],
            ['label' => 'API Check', 'link' => 'api_smm_order_check.php', 'icon' => 'fa-plug'],
            ['label' => 'Provider Logs', 'link' => 'smm_logs.php', 'icon' => 'fa-file-medical-alt'],
            ['label' => 'Bulk Edit', 'link' => 'bulk_edit.php', 'icon' => 'fa-edit']
        ]
    ],
    [
        'label' => 'Digital Store',
        'link' => '#',
        'icon' => 'fa-store',
        'color' => '#3b82f6', 
        'children' => [
            ['label' => 'Dashboard', 'link' => 'sub_dashboard.php', 'icon' => 'fa-chart-pie'],
            ['label' => 'All Products', 'link' => 'products.php', 'icon' => 'fa-box-open'],
            ['label' => 'Categories', 'link' => 'categories.php', 'icon' => 'fa-layer-group'],
            ['label' => 'Variations', 'link' => 'variations.php', 'icon' => 'fa-sliders-h'],
            ['label' => 'Sub Orders', 'link' => 'orders.php', 'icon' => 'fa-file-invoice'],
            ['label' => 'Digital Orders', 'link' => 'digital_orders.php', 'icon' => 'fa-download'],
            ['label' => 'File Manager', 'link' => 'downloads_manager.php', 'icon' => 'fa-cloud-upload-alt']
        ]
    ],
    [
        'label' => 'Crypto / P2P',
        'link' => '#',
        'icon' => 'fa-bitcoin',
        'color' => '#f59e0b', 
        'children' => [
            ['label' => 'Crypto Orders', 'link' => 'crypto_orders.php', 'icon' => 'fa-receipt'],
            ['label' => 'Exchanges', 'link' => 'crypto_exchanges.php', 'icon' => 'fa-exchange-alt'],
            ['label' => 'Settings', 'link' => 'crypto_settings.php', 'icon' => 'fa-cog']
        ]
    ],
    [
        'label' => 'Users & Staff',
        'link' => '#',
        'icon' => 'fa-users',
        'color' => '#10b981', 
        'children' => [
            ['label' => 'User Manager', 'link' => 'users.php', 'icon' => 'fa-user-friends'],
            ['label' => 'Staff Manager', 'link' => 'staff_manager.php', 'icon' => 'fa-user-shield'],
            ['label' => 'Payment Logs', 'link' => 'payments.php', 'icon' => 'fa-wallet'],
            ['label' => 'Payment Methods', 'link' => 'methods.php', 'icon' => 'fa-money-check-alt'],
            ['label' => 'Support Tickets', 'link' => 'tickets.php', 'icon' => 'fa-headset']
        ]
    ],
    [
        'label' => 'Marketing Tools',
        'link' => '#',
        'icon' => 'fa-bullhorn',
        'color' => '#ef4444', 
        'children' => [
            ['label' => 'Broadcast', 'link' => 'broadcast.php', 'icon' => 'fa-paper-plane'],
            ['label' => 'Push Notify', 'link' => 'push_notifications.php', 'icon' => 'fa-bell'],
            ['label' => 'WhatsApp Leads', 'link' => 'whatsapp_leads.php', 'icon' => 'fab fa-whatsapp'],
            ['label' => 'Promo Codes', 'link' => 'promo_codes.php', 'icon' => 'fa-ticket-alt'],
            ['label' => 'Spin Wheel', 'link' => 'wheel_prizes.php', 'icon' => 'fa-dharmachakra'],
            ['label' => 'Flash Deals', 'link' => 'flash_manage.php', 'icon' => 'fa-bolt'],
            ['label' => 'Card Designer', 'link' => 'card_designer.php', 'icon' => 'fa-paint-brush']
        ]
    ],
    [
        'label' => 'Publishing',
        'link' => '#', 'icon' => 'fa-pen', 'color' => '#7545c1',
        'children' => [
            ['label' => 'Blog Manager', 'link' => 'blog_manager.php', 'icon' => 'fa-blog'],
            ['label' => 'Page metadata', 'link' => 'site_seo.php', 'icon' => 'fa-heading'],
            ['label' => 'AI Engine', 'link' => 'ai_manager.php', 'icon' => 'fa-brain']
        ]
    ],
    [
        'label' => 'Site Content',
        'link' => '#',
        'icon' => 'fa-palette',
        'color' => '#14b8a6', 
        'children' => [
            ['label' => 'Brand & appearance', 'link' => 'theme_editor.php', 'icon' => 'fa-palette'],
            ['label' => 'Rental panels', 'link' => 'rental_manager.php', 'icon' => 'fa-globe'],
            ['label' => 'Admin shortcuts', 'link' => 'admin_menu_manager.php', 'icon' => 'fa-bars'],
            ['label' => 'Contact inbox', 'link' => 'inbox.php', 'icon' => 'fa-envelope'],
            ['label' => 'Audio Manager', 'link' => 'manage_audio.php', 'icon' => 'fa-music'],
            ['label' => 'Tutorials', 'link' => 'tutorials.php', 'icon' => 'fa-book'],
            ['label' => 'Testimonials', 'link' => 'testimonials.php', 'icon' => 'fa-star'],
            ['label' => 'Menu Builder', 'link' => 'menus.php', 'icon' => 'fa-bars']
        ]
    ],
    [
        'label' => 'System Core',
        'link' => '#',
        'icon' => 'fa-cogs',
        'color' => '#64748b', 
        'children' => [
            ['label' => 'Main Settings', 'link' => 'settings.php', 'icon' => 'fa-sliders-h'],
            ['label' => 'System Controls', 'link' => 'system_controls.php', 'icon' => 'fa-microchip'],
            ['label' => 'Google Config', 'link' => 'google_settings.php', 'icon' => 'fa-google'],
            ['label' => 'Login security', 'link' => 'security.php', 'icon' => 'fa-lock'],
            ['label' => 'VPN Security', 'link' => 'vpn_settings.php', 'icon' => 'fa-shield-alt'],
            ['label' => 'Secure Vault', 'link' => 'secure_vault.php', 'icon' => 'fa-key']
        ]
    ],
    [
        'label' => 'Maintenance',
        'link' => '#',
        'icon' => 'fa-tools',
        'color' => '#0f172a', 
        'children' => [
            ['label' => 'Panel Reports', 'link' => 'reports.php', 'icon' => 'fa-chart-line'],
            ['label' => 'Cron Jobs', 'link' => 'cron_jobs.php', 'icon' => 'fa-clock'],
            ['label' => 'Activity Log', 'link' => 'activity_log.php', 'icon' => 'fa-clipboard-list'],
            ['label' => 'Update Logs', 'link' => 'updates_log.php', 'icon' => 'fa-sync'],
            ['label' => 'GitHub Sync', 'link' => 'github_sync.php', 'icon' => 'fa-code-branch']
        ]
    ]
];
}
function lfAdminPages(): array {
    $pages=[];
    foreach (lfAdminGroups() as $group) {
        foreach ($group['children']?:[$group] as $page) {
            if (is_file(__DIR__.'/../panel/'.$page['link'])) $pages[$page['link']]=$page['label'];
        }
    }
    return $pages;
}
