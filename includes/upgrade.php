<?php
require_once __DIR__.'/connections.php';
// A completed migration records the exact scripts used, including CLI updates.
function lfUpgradeRevision(): string
{
    return hash('sha256', hash_file('sha256', __FILE__).hash_file('sha256', __DIR__.'/schema.php'));
}

// Restartable DDL for clean installs and existing Likexfollow databases.
function lfUpgrade(PDO $db, bool $fresh = false): void
{
    if (!$db->query("SELECT GET_LOCK(CONCAT('lf-migrate-',MD5(DATABASE())),5)")->fetchColumn()) {
        throw new RuntimeException('Another upgrade is running.');
    }
    try {
        $db->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach (explode(';',require __DIR__.'/schema.php') as $sql) {
                if (trim($sql) !== '') $db->exec($sql);
            }
        } finally { $db->exec('SET FOREIGN_KEY_CHECKS=1'); }
        $defs = [
            'payment_methods'=>['mail_sender'=>'VARCHAR(255)','mail_auth_host'=>'VARCHAR(255)','callback_secret'=>'TEXT'],
            'email_payments'=>['verified_method_id'=>'INT'],
            'tickets'=>['smm_order_id'=>'INT DEFAULT NULL'],
            'smm_orders'=>[
                'provider_id'=>'INT DEFAULT 0','cost'=>'DECIMAL(15,4) DEFAULT 0','api_error'=>'TEXT',
                'service_name'=>'VARCHAR(255)','comments'=>'TEXT','last_refill_request_at'=>'DATETIME',
                'remote_service'=>'VARCHAR(100)','dispatch_state'=>"VARCHAR(16) NOT NULL DEFAULT 'ready'",
                'next_check_at'=>'DATETIME','refund_paid'=>'DECIMAL(15,2) DEFAULT NULL',
                'request_key'=>'CHAR(64) CHARACTER SET ascii','request_digest'=>'CHAR(64)',
                'runs'=>'INT NOT NULL DEFAULT 1','interval_minutes'=>'INT DEFAULT NULL',
                'completed_at'=>'DATETIME','cost_locked'=>'TINYINT DEFAULT 0'
            ],
            'smm_services'=>['owner_disabled'=>'TINYINT NOT NULL DEFAULT 0'],
            'site_seo'=>['page_url'=>'VARCHAR(255)'],
            'payments'=>['method_id'=>'INT','promo_id'=>'INT','bonus_amount'=>'DECIMAL(12,2) NOT NULL DEFAULT 0'],
            'promo_codes'=>['expires_at'=>'DATETIME'],
            'admin_logs'=>['browser'=>"VARCHAR(100) DEFAULT 'Unknown'",'os'=>"VARCHAR(50) DEFAULT 'Unknown'"],
            'users'=>[
                'username'=>'VARCHAR(150)','timezone'=>"VARCHAR(64) DEFAULT 'Asia/Karachi'",
                'two_step_auth'=>'TINYINT NOT NULL DEFAULT 0','mail_code_sent_at'=>'DATETIME',
                'verification_sent_at'=>'DATETIME','remember_expires_at'=>'DATETIME',
                'custom_rate'=>'DECIMAL(5,2) NOT NULL DEFAULT 0','admin_note'=>'TEXT','status'=>"ENUM('active','banned') DEFAULT 'active'",
                'last_login'=>'DATETIME','last_ip'=>'VARCHAR(50)','is_verified_badge'=>'TINYINT DEFAULT 0',
                'is_verified'=>'TINYINT DEFAULT 0','verification_token'=>'VARCHAR(100)','ban_reason'=>'TEXT',
                'ban_show_contact'=>'TINYINT DEFAULT 0','role'=>"ENUM('user','admin','staff') NOT NULL DEFAULT 'user'",
                'permissions'=>'TEXT','phone'=>'VARCHAR(50)','one_signal_id'=>'VARCHAR(255)'
            ],
            'ai_settings'=>['lf_secret'=>'TEXT','created_at'=>'TIMESTAMP DEFAULT CURRENT_TIMESTAMP'],
            'products'=>['original_price'=>'DECIMAL(10,2) DEFAULT 0','language'=>"VARCHAR(50) DEFAULT 'English'",'cost_price'=>'DECIMAL(15,2) DEFAULT 0'],
            'settings'=>['child_panel_price'=>'DECIMAL(12,2) DEFAULT NULL','rental_panel_price'=>'DECIMAL(12,2) DEFAULT NULL']
        ];
        foreach ($defs as $table=>$columns) {
            $known = $db->query("SHOW COLUMNS FROM $table")->fetchAll(PDO::FETCH_COLUMN);
            $ops = [];
            foreach ($columns as $name=>$type) {
                if (!in_array($name,$known,true)) $ops[] = "ADD COLUMN $name $type";
            }
            if ($ops) $db->exec("ALTER TABLE $table ".implode(', ',$ops));
            if ($table==='users' && !in_array('role',$known,true)) {
                $db->exec("UPDATE users SET role='admin' WHERE is_admin=1");
            }
            if ($table==='smm_services' && !in_array('owner_disabled',$known,true)) {
                $db->exec('UPDATE smm_services SET owner_disabled=1 WHERE is_active=0');
            }
        }
        foreach (['smm_providers'=>'api_key','payment_methods'=>'auto_email_pass'] as $table=>$field) {
            $type=$db->query("SHOW COLUMNS FROM $table LIKE '$field'")->fetch(PDO::FETCH_ASSOC);
            if (!$type || !str_contains(strtolower($type['Type']),'text')) $db->exec("ALTER TABLE $table MODIFY $field TEXT");
        }
        lfProtectLegacy($db);
        $rateCols=array_column($db->query("SHOW COLUMNS FROM user_custom_rates")->fetchAll(PDO::FETCH_ASSOC),'Type','Field');
        if (str_contains($rateCols['target_id'],'int')) {
            $db->exec("ALTER TABLE user_custom_rates MODIFY target_id VARCHAR(255) NOT NULL");
        }
        if (str_starts_with($rateCols['target_type'],'enum(') && !str_contains($rateCols['target_type'],"'category'")) {
            $db->exec("ALTER TABLE user_custom_rates MODIFY target_type ENUM('provider','category','service') NOT NULL");
        }
        $remoteType=$db->query("SHOW COLUMNS FROM smm_orders LIKE 'provider_order_id'")->fetch(PDO::FETCH_ASSOC);
        if ($remoteType && str_contains(strtolower($remoteType['Type']),'int')) {
            $db->exec('ALTER TABLE smm_orders MODIFY provider_order_id VARCHAR(128) DEFAULT NULL');
        }
        $keys=$db->query('SHOW INDEX FROM smm_orders')->fetchAll(PDO::FETCH_COLUMN,2);
        if (!in_array('lf_request',$keys,true)) $db->exec('ALTER TABLE smm_orders ADD UNIQUE KEY lf_request(user_id,request_key)');
        if (!in_array('lf_queue',$keys,true)) $db->exec('ALTER TABLE smm_orders ADD KEY lf_queue(status,dispatch_state,next_check_at,id)');
        if (!in_array('lf_created',$keys,true)) $db->exec('ALTER TABLE smm_orders ADD KEY lf_created(created_at)');
        if (!in_array('lf_buyer_date',$keys,true)) $db->exec('ALTER TABLE smm_orders ADD KEY lf_buyer_date(user_id,created_at)');
        foreach (['tickets'=>['lf_buyer_tickets'=>'user_id,updated_at,id','lf_box'=>'status,updated_at,id'],
                  'ticket_messages'=>['lf_thread'=>'ticket_id,id']] as $table=>$indexes) {
            $existing=$db->query("SHOW INDEX FROM $table")->fetchAll(PDO::FETCH_COLUMN,2);
            foreach ($indexes as $name=>$cols) {
                if (!in_array($name,$existing,true)) $db->exec("ALTER TABLE $table ADD KEY $name ($cols)");
            }
        }
        // Never infer a previous refund or change a legacy balance.
        $db->exec("UPDATE smm_orders SET dispatch_state='review', api_error='Confirm previous provider acceptance' WHERE status='pending' AND COALESCE(provider_order_id,'') NOT IN ('','0') AND dispatch_state='ready'");
        $db->exec("UPDATE site_seo SET page_url=CONCAT('/',page_name) WHERE page_url IS NULL AND page_name LIKE '%.php'");
        foreach ([
            "lf_claim_attempts (user_id INT NOT NULL,created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(user_id,created_at), INDEX(created_at))",
            "lf_callback_events (method_id INT NOT NULL,event_id VARCHAR(96) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,payment_id INT NOT NULL UNIQUE,digest CHAR(64) NOT NULL,processed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(method_id,event_id))",
            "lf_deposit_refs (method VARCHAR(100), txn VARCHAR(255), payment_id INT, PRIMARY KEY(method,txn))",
            "lf_runs (job VARCHAR(60) PRIMARY KEY, started_at DATETIME, finished_at DATETIME, succeeded_at DATETIME, result VARCHAR(24), detail VARCHAR(255))",
            "lf_inquiries (id BIGINT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(90) NOT NULL, email VARCHAR(190) NOT NULL, subject VARCHAR(150) NOT NULL, message TEXT NOT NULL, state VARCHAR(18) DEFAULT 'new', created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX(state,id),INDEX(email,created_at))",
            "lf_adjustments (id INT AUTO_INCREMENT PRIMARY KEY, admin_id INT, user_id INT, amount DECIMAL(12,2), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "refill_requests (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, order_id VARCHAR(255) NOT NULL, provider_id INT DEFAULT 0, api_order_id VARCHAR(255), refill_type VARCHAR(20) DEFAULT 'manual', status VARCHAR(50) DEFAULT 'Pending', api_response TEXT, date TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(order_id,user_id))",
            "seo_blog_categories (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255) NOT NULL, slug VARCHAR(255) UNIQUE NOT NULL)",
            "seo_blogs (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, slug VARCHAR(255) UNIQUE NOT NULL, category_id INT DEFAULT 0, content LONGTEXT, meta_title VARCHAR(255), meta_description VARCHAR(500), primary_keyword VARCHAR(255), lsi_keywords TEXT, featured_image VARCHAR(255), views INT DEFAULT 0, status INT DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
            "lf_exchange_requests (user_id INT NOT NULL, request_id CHAR(32) NOT NULL, PRIMARY KEY(user_id,request_id))",
            "lf_ai_quota (user_id INT PRIMARY KEY,window_start DATETIME NOT NULL,hits INT NOT NULL)",
            "lf_flash_plans (flash_id INT PRIMARY KEY, variation_id INT NOT NULL)",
            "lf_rental_history (id BIGINT AUTO_INCREMENT PRIMARY KEY,rental_id INT NOT NULL,actor INT NOT NULL,event VARCHAR(100) NOT NULL,created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX(rental_id,id))",
            "panel_rentals (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, panel_type VARCHAR(50), domain VARCHAR(255), admin_user VARCHAR(100), admin_pass VARCHAR(255), currency VARCHAR(10), price_per_month DECIMAL(12,2), status VARCHAR(30) DEFAULT 'Pending', expiry_date DATETIME, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)"
        ] as $definition) {
            $db->exec("CREATE TABLE IF NOT EXISTS $definition ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        if (!$db->query("SHOW COLUMNS FROM panel_rentals LIKE 'lf_auto_renew'")->fetch()) {
            // Existing active plans retain their previous billing schedule.
            $db->exec('ALTER TABLE panel_rentals ADD COLUMN lf_auto_renew TINYINT NOT NULL DEFAULT 1');
        }
        $db->exec("INSERT IGNORE INTO seo_blog_categories(name,slug) VALUES('Updates','updates')");
        if ($fresh) {
            $stmt = $db->prepare('INSERT IGNORE INTO settings(setting_key,setting_value) VALUES (?,?)');
            foreach (['site_name'=>'Israr Liaqat','currency_symbol'=>'PKR','google_login'=>'0','google_client_id'=>'','google_client_secret'=>'','security_login_alert'=>'0','security_ip_lock'=>'1'] as $k=>$v) $stmt->execute([$k,$v]);
            if (!$db->query('SELECT COUNT(*) FROM navigation')->fetchColumn()) {
                $stmt=$db->prepare('INSERT INTO navigation(label,link,icon,sort_order) VALUES (?,?,?,?)');
                $i=0;
                foreach (['Dashboard'=>['index','house'],'New Order'=>['smm_order','cart-plus'],'Orders'=>['smm_history','clock'],'Add Funds'=>['add-funds','wallet'],'Mass Order'=>['mass_order','layer-group'],'Support'=>['tickets','headset'],'Profile'=>['profile','user']] as $label=>[$file,$icon]) {
                    $stmt->execute([$label,$file.'.php','fa-solid fa-'.$icon,++$i]);
                }
            }
        }
        $stamp = $db->prepare("INSERT INTO settings(setting_key,setting_value) VALUES (?,?)
            ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
        $stamp->execute(['lf_schema_applied_utc',gmdate('Y-m-d H:i:s')]);
        $stamp->execute(['lf_schema_revision',lfUpgradeRevision()]);
    } finally { $db->query("SELECT RELEASE_LOCK(CONCAT('lf-migrate-',MD5(DATABASE())))"); }
}
