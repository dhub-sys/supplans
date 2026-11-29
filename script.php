<?php
\defined('_JEXEC') or die;
use Joomla\CMS\Factory;
class Com_SupportplansInstallerScript
{
 public function install($parent):bool{return $this->ensureSchema();}
 public function update($parent):bool{return $this->ensureSchema();}
 public function postflight($type,$parent):bool
 {
  $ok=$this->ensureSchema();
  // Files removed in later versions (Joomla upgrades do not delete them).
  foreach(['/components/com_supportplans/tmpl/offers/default_variables.php'] as $obsolete){ if(is_file(JPATH_SITE.$obsolete)) @unlink(JPATH_SITE.$obsolete); }
  // Bundled system plugins: the launcher opens the Service Hub in a new tab from the
  // Joomla administrator; nocpnb hides the Web357 cookie banner inside the Service Hub.
  $this->installSystemPlugin('supportplanslauncher','System - Dashboard Launcher','Visible top-level Dashboard launcher');
  $this->installSystemPlugin('supportplansnocpnb','System - Dashboard No CPNB','Hides Web357 CPNB inside the Dashboard Service Hub');
  // Scheduled Task routine "Dashboard – Ειδοποιήσεις" (v1.12.0).
  $this->installPlugin('task','supportplansnotify','plg_task_supportplansnotify','PLG_TASK_SUPPORTPLANSNOTIFY_XML_DESCRIPTION');
  $this->syncMedia($parent);
  if($ok) $this->migrateOfferBlocks();
  return $ok;
 }
 private function ensureSchema():bool
 {
  $db=Factory::getContainer()->get('DatabaseDriver');

  // Full standalone schema: a fresh Joomla installation does not need any previous version.
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_serviceplans` (`id` int unsigned NOT NULL AUTO_INCREMENT,`name` varchar(100) NOT NULL,`billing_mode` varchar(20) NOT NULL DEFAULT 'prepaid',`hourly_rate` decimal(10,2) NOT NULL DEFAULT 0.00,`subscription_months` int unsigned NOT NULL DEFAULT 1,`total_minutes` int unsigned NOT NULL,`total_cost` decimal(10,2) NOT NULL,`min_minutes` int unsigned NOT NULL DEFAULT 30,`step_minutes` int unsigned NOT NULL DEFAULT 5,`description` text NULL,`pdf_title` varchar(255) NOT NULL DEFAULT '',`pdf_section_title` varchar(255) NOT NULL DEFAULT '',`pdf_work_title` varchar(255) NOT NULL DEFAULT '',`pdf_footer_title` varchar(255) NOT NULL DEFAULT '',`published` tinyint NOT NULL DEFAULT 1,`created` datetime NOT NULL,`modified` datetime NULL,PRIMARY KEY (`id`),UNIQUE KEY `idx_name` (`name`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_plans` (`id` int unsigned NOT NULL AUTO_INCREMENT,`sequence_no` int unsigned NOT NULL DEFAULT 0,`user_id` int unsigned NOT NULL DEFAULT 0,`customer_name` varchar(190) NOT NULL DEFAULT '',`supported_websites` varchar(500) NOT NULL DEFAULT '',`form_number` varchar(80) NOT NULL DEFAULT '',`service_plan_id` int unsigned NOT NULL DEFAULT 0,`plan_type` varchar(190) NOT NULL DEFAULT '',`billing_mode` varchar(20) NOT NULL DEFAULT 'prepaid',`subscription_months` int unsigned NOT NULL DEFAULT 1,`purchase_date` date NOT NULL,`initial_minutes` int unsigned NOT NULL,`hourly_rate` decimal(10,2) NOT NULL,`initial_amount` decimal(10,2) NOT NULL,`min_minutes` int unsigned NOT NULL DEFAULT 30,`step_minutes` int unsigned NOT NULL DEFAULT 5,`plan_description` text NULL,`vat_rate` decimal(5,2) NOT NULL DEFAULT 24.00,`status` varchar(20) NOT NULL DEFAULT 'active',`share_token` varchar(100) NOT NULL DEFAULT '',`created` datetime NOT NULL,PRIMARY KEY (`id`),UNIQUE KEY `idx_sequence_no` (`sequence_no`),KEY `idx_service_plan_id` (`service_plan_id`),KEY `idx_status` (`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_entries` (`id` int unsigned NOT NULL AUTO_INCREMENT,`plan_id` int unsigned NOT NULL,`request_date` varchar(100) NOT NULL,`work_type` varchar(190) NOT NULL,`description` text NULL,`actual_minutes` int unsigned NOT NULL,`billable_minutes` int unsigned NOT NULL,`cost` decimal(10,2) NOT NULL,`created` datetime NOT NULL,PRIMARY KEY (`id`),KEY `idx_plan_id` (`plan_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  // Offers module (v1.1.0).
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_offer_services` (`id` int unsigned NOT NULL AUTO_INCREMENT,`kind` varchar(20) NOT NULL DEFAULT 'service',`name` varchar(190) NOT NULL,`section_title` varchar(255) NOT NULL DEFAULT '',`table_label` varchar(255) NOT NULL DEFAULT '',`body` mediumtext NULL,`lists` mediumtext NULL,`price` decimal(10,2) NOT NULL DEFAULT 0.00,`show_description` tinyint NOT NULL DEFAULT 1,`in_table` tinyint NOT NULL DEFAULT 1,`page_break` tinyint NOT NULL DEFAULT 0,`space_before` smallint NOT NULL DEFAULT 5,`published` tinyint NOT NULL DEFAULT 1,`ordering` int NOT NULL DEFAULT 0,`created` datetime NOT NULL,`modified` datetime NULL,PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_offer_templates` (`id` int unsigned NOT NULL AUTO_INCREMENT,`name` varchar(190) NOT NULL,`doc_title` text NULL,`doc_subtitle` varchar(255) NOT NULL DEFAULT '',`footer_title` varchar(255) NOT NULL DEFAULT '',`pricing_title` varchar(255) NOT NULL DEFAULT '',`payment_text` mediumtext NULL,`terms_title` varchar(255) NOT NULL DEFAULT '',`terms_body` mediumtext NULL,`vat_rate` decimal(5,2) NOT NULL DEFAULT 24.00,`show_banks` tinyint NOT NULL DEFAULT 1,`show_header` tinyint NOT NULL DEFAULT 1,`header_logo` smallint NOT NULL DEFAULT 28,`header_gap` smallint NOT NULL DEFAULT 6,`pricing_break` tinyint NOT NULL DEFAULT 0,`pricing_space` smallint NOT NULL DEFAULT 5,`terms_break` tinyint NOT NULL DEFAULT 0,`terms_space` smallint NOT NULL DEFAULT 5,`header_text` varchar(255) NOT NULL DEFAULT '',`intro_title` varchar(255) NOT NULL DEFAULT '',`intro_body` mediumtext NULL,`intro_lists` mediumtext NULL,`items` mediumtext NULL,`variables` mediumtext NULL,`published` tinyint NOT NULL DEFAULT 1,`created` datetime NOT NULL,`modified` datetime NULL,PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_offers` (`id` int unsigned NOT NULL AUTO_INCREMENT,`offer_number` varchar(40) NOT NULL DEFAULT '',`offer_date` date NOT NULL,`customer_name` varchar(190) NOT NULL DEFAULT '',`project_name` varchar(190) NOT NULL DEFAULT '',`template_id` int unsigned NOT NULL DEFAULT 0,`doc_title` text NULL,`doc_subtitle` varchar(255) NOT NULL DEFAULT '',`footer_title` varchar(255) NOT NULL DEFAULT '',`pricing_title` varchar(255) NOT NULL DEFAULT '',`payment_text` mediumtext NULL,`terms_title` varchar(255) NOT NULL DEFAULT '',`terms_body` mediumtext NULL,`vat_rate` decimal(5,2) NOT NULL DEFAULT 24.00,`show_banks` tinyint NOT NULL DEFAULT 1,`show_header` tinyint NOT NULL DEFAULT 1,`header_logo` smallint NOT NULL DEFAULT 28,`header_gap` smallint NOT NULL DEFAULT 6,`pricing_break` tinyint NOT NULL DEFAULT 0,`pricing_space` smallint NOT NULL DEFAULT 5,`terms_break` tinyint NOT NULL DEFAULT 0,`terms_space` smallint NOT NULL DEFAULT 5,`header_text` varchar(255) NOT NULL DEFAULT '',`intro_title` varchar(255) NOT NULL DEFAULT '',`intro_body` mediumtext NULL,`intro_lists` mediumtext NULL,`status` varchar(20) NOT NULL DEFAULT 'draft',`notes` text NULL,`variables` mediumtext NULL,`created` datetime NOT NULL,`modified` datetime NULL,PRIMARY KEY (`id`),KEY `idx_status` (`status`),KEY `idx_template_id` (`template_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_offer_items` (`id` int unsigned NOT NULL AUTO_INCREMENT,`offer_id` int unsigned NOT NULL,`service_id` int unsigned NOT NULL DEFAULT 0,`kind` varchar(20) NOT NULL DEFAULT 'service',`ordering` int NOT NULL DEFAULT 0,`show_description` tinyint NOT NULL DEFAULT 1,`in_table` tinyint NOT NULL DEFAULT 1,`page_break` tinyint NOT NULL DEFAULT 0,`space_before` smallint NOT NULL DEFAULT 5,`section_title` varchar(255) NOT NULL DEFAULT '',`table_label` varchar(255) NOT NULL DEFAULT '',`body` mediumtext NULL,`lists` mediumtext NULL,`price` decimal(10,2) NOT NULL DEFAULT 0.00,`discount` decimal(10,2) NOT NULL DEFAULT 0.00,PRIMARY KEY (`id`),KEY `idx_offer_id` (`offer_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();

  // Clients & notifications (v1.12.0).
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_clients` (`id` int unsigned NOT NULL AUTO_INCREMENT,`name` varchar(190) NOT NULL DEFAULT '',`company` varchar(190) NOT NULL DEFAULT '',`email` varchar(190) NOT NULL,`notes` text NULL,`status` varchar(20) NOT NULL DEFAULT 'active',`unsubscribed_at` datetime NULL,`created` datetime NOT NULL,`modified` datetime NULL,PRIMARY KEY (`id`),UNIQUE KEY `idx_email` (`email`),KEY `idx_status` (`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_catalog` (`id` int unsigned NOT NULL AUTO_INCREMENT,`name` varchar(190) NOT NULL,`description` text NULL,`price` decimal(10,2) NULL,`duration_months` smallint unsigned NOT NULL DEFAULT 12,`reminder_days` varchar(100) NOT NULL DEFAULT '',`expired_text` mediumtext NULL,`auto_remind` tinyint NOT NULL DEFAULT 1,`published` tinyint NOT NULL DEFAULT 1,`ordering` int NOT NULL DEFAULT 0,`created` datetime NOT NULL,`modified` datetime NULL,PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_client_services` (`id` int unsigned NOT NULL AUTO_INCREMENT,`client_id` int unsigned NOT NULL,`catalog_id` int unsigned NOT NULL DEFAULT 0,`label` varchar(190) NOT NULL DEFAULT '',`price` decimal(10,2) NULL,`duration_months` smallint unsigned NOT NULL DEFAULT 12,`start_date` date NULL,`expiry_date` date NULL,`reminder_days` varchar(100) NOT NULL DEFAULT '',`auto_remind` tinyint NOT NULL DEFAULT 1,`status` varchar(20) NOT NULL DEFAULT 'active',`notes` text NULL,`created` datetime NOT NULL,`modified` datetime NULL,PRIMARY KEY (`id`),KEY `idx_client_id` (`client_id`),KEY `idx_catalog_id` (`catalog_id`),KEY `idx_expiry` (`status`,`expiry_date`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_notify_reports` (`id` int unsigned NOT NULL AUTO_INCREMENT,`client_service_id` int unsigned NOT NULL,`period` varchar(100) NOT NULL DEFAULT '',`summary` mediumtext NULL,`items` mediumtext NULL,`status` varchar(20) NOT NULL DEFAULT 'draft',`sent` datetime NULL,`created` datetime NOT NULL,`modified` datetime NULL,PRIMARY KEY (`id`),KEY `idx_client_service_id` (`client_service_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_notify_campaigns` (`id` int unsigned NOT NULL AUTO_INCREMENT,`subject` varchar(255) NOT NULL DEFAULT '',`body` mediumtext NULL,`audience` text NULL,`status` varchar(20) NOT NULL DEFAULT 'draft',`recipients` int unsigned NOT NULL DEFAULT 0,`created` datetime NOT NULL,`modified` datetime NULL,`queued` datetime NULL,PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_sites` (`id` int unsigned NOT NULL AUTO_INCREMENT,`client_id` int unsigned NOT NULL DEFAULT 0,`domain` varchar(190) NOT NULL,`cms` varchar(20) NOT NULL DEFAULT 'joomla',`status` varchar(20) NOT NULL DEFAULT 'active',`notes` text NULL,`last_update` datetime NULL,`created` datetime NOT NULL,`modified` datetime NULL,PRIMARY KEY (`id`),UNIQUE KEY `idx_domain` (`domain`),KEY `idx_client_id` (`client_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_site_items` (`id` int unsigned NOT NULL AUTO_INCREMENT,`site_id` int unsigned NOT NULL,`name` varchar(190) NOT NULL,`version` varchar(50) NOT NULL DEFAULT '',`is_core` tinyint NOT NULL DEFAULT 0,`modified` datetime NULL,PRIMARY KEY (`id`),UNIQUE KEY `idx_site_name` (`site_id`,`name`),KEY `idx_name` (`name`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_update_rounds` (`id` int unsigned NOT NULL AUTO_INCREMENT,`title` varchar(255) NOT NULL DEFAULT '',`entries` mediumtext NULL,`plan` mediumtext NULL,`status` varchar(20) NOT NULL DEFAULT 'draft',`sites` int unsigned NOT NULL DEFAULT 0,`messages` int unsigned NOT NULL DEFAULT 0,`created` datetime NOT NULL,`modified` datetime NULL,`applied` datetime NULL,PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_site_updates` (`id` int unsigned NOT NULL AUTO_INCREMENT,`round_id` int unsigned NOT NULL DEFAULT 0,`site_id` int unsigned NOT NULL,`name` varchar(190) NOT NULL,`old_version` varchar(50) NOT NULL DEFAULT '',`new_version` varchar(50) NOT NULL DEFAULT '',`created` datetime NOT NULL,PRIMARY KEY (`id`),KEY `idx_site_id` (`site_id`),KEY `idx_round_id` (`round_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_notify_messages` (`id` int unsigned NOT NULL AUTO_INCREMENT,`client_id` int unsigned NOT NULL DEFAULT 0,`service_id` int unsigned NULL,`campaign_id` int unsigned NULL,`service_ids` varchar(1000) NOT NULL DEFAULT '',`kind` varchar(20) NOT NULL,`ref` varchar(190) NULL,`to_email` varchar(190) NOT NULL,`subject` varchar(255) NOT NULL DEFAULT '',`body` mediumtext NULL,`unsub_url` varchar(500) NOT NULL DEFAULT '',`status` varchar(20) NOT NULL DEFAULT 'queued',`attempts` tinyint unsigned NOT NULL DEFAULT 0,`last_error` text NULL,`created` datetime NOT NULL,`scheduled` datetime NOT NULL,`claimed` datetime NULL,`sent` datetime NULL,PRIMARY KEY (`id`),UNIQUE KEY `idx_ref` (`ref`),KEY `idx_queue` (`status`,`scheduled`),KEY `idx_client_id` (`client_id`),KEY `idx_campaign_id` (`campaign_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  // Reminder days already covered per client service and expiry (v1.13.0, grouped reminders).
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_notify_sent` (`id` int unsigned NOT NULL AUTO_INCREMENT,`service_id` int unsigned NOT NULL,`expiry_date` date NOT NULL,`offset_days` smallint NOT NULL,`message_id` int unsigned NOT NULL DEFAULT 0,`created` datetime NOT NULL,PRIMARY KEY (`id`),UNIQUE KEY `idx_service_offset` (`service_id`,`expiry_date`,`offset_days`),KEY `idx_message_id` (`message_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  // Payments / renewals per client service (v1.15.0).
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_renewals` (`id` int unsigned NOT NULL AUTO_INCREMENT,`service_id` int unsigned NOT NULL,`client_id` int unsigned NOT NULL DEFAULT 0,`old_expiry` date NULL,`old_status` varchar(20) NOT NULL DEFAULT 'active',`new_expiry` date NOT NULL,`paid_on` date NOT NULL,`amount` decimal(10,2) NULL,`note` varchar(1000) NOT NULL DEFAULT '',`created` datetime NOT NULL,`created_by` int unsigned NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_service_id` (`service_id`),KEY `idx_client_id` (`client_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  // Activity log of the whole Service Hub (v1.18.0).
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_activity` (`id` int unsigned NOT NULL AUTO_INCREMENT,`created` datetime NOT NULL,`user_id` int unsigned NOT NULL DEFAULT 0,`username` varchar(150) NOT NULL DEFAULT '',`ip` varchar(45) NOT NULL DEFAULT '',`area` varchar(60) NOT NULL DEFAULT '',`action` varchar(190) NOT NULL DEFAULT '',`task` varchar(60) NOT NULL DEFAULT '',`item_id` int unsigned NOT NULL DEFAULT 0,`item` varchar(255) NOT NULL DEFAULT '',`result` varchar(10) NOT NULL DEFAULT 'ok',`message` text NULL,`details` text NULL,PRIMARY KEY (`id`),KEY `idx_created` (`created`),KEY `idx_area` (`area`),KEY `idx_username` (`username`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  // Website structure proposals (v1.23.0): sitemap tree + content suggestions per section.
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_structures` (`id` int unsigned NOT NULL AUTO_INCREMENT,`number` varchar(40) NOT NULL DEFAULT '',`proposal_date` date NOT NULL,`customer_name` varchar(190) NOT NULL DEFAULT '',`project_name` varchar(190) NOT NULL DEFAULT '',`doc_title` varchar(255) NOT NULL DEFAULT '',`doc_subtitle` varchar(255) NOT NULL DEFAULT '',`intro_title` varchar(255) NOT NULL DEFAULT '',`intro_body` mediumtext NULL,`sitemap_title` varchar(255) NOT NULL DEFAULT '',`content_title` varchar(255) NOT NULL DEFAULT '',`outro_title` varchar(255) NOT NULL DEFAULT '',`outro_body` mediumtext NULL,`tree` mediumtext NULL,`status` varchar(20) NOT NULL DEFAULT 'draft',`notes` text NULL,`created` datetime NOT NULL,`modified` datetime NULL,PRIMARY KEY (`id`),KEY `idx_status` (`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  // Offers sent by email from the Dashboard (v1.24.0).
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_offer_sends` (`id` int unsigned NOT NULL AUTO_INCREMENT,`doc_type` varchar(20) NOT NULL DEFAULT 'offer',`offer_id` int unsigned NOT NULL DEFAULT 0,`to_email` varchar(255) NOT NULL DEFAULT '',`cc` varchar(500) NOT NULL DEFAULT '',`subject` varchar(255) NOT NULL DEFAULT '',`attachment` varchar(255) NOT NULL DEFAULT '',`with_link` tinyint NOT NULL DEFAULT 0,`username` varchar(150) NOT NULL DEFAULT '',`sent` datetime NOT NULL,PRIMARY KEY (`id`),KEY `idx_offer` (`offer_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  // Payment reminders for issued, unpaid invoices (v1.31.0).
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_invoices` (`id` int unsigned NOT NULL AUTO_INCREMENT,`client_id` int unsigned NOT NULL DEFAULT 0,`email` varchar(255) NOT NULL DEFAULT '',`name` varchar(190) NOT NULL DEFAULT '',`invoice_number` varchar(80) NOT NULL DEFAULT '',`invoice_date` date NULL,`amount` decimal(12,2) NOT NULL DEFAULT 0.00,`interval_days` smallint unsigned NOT NULL DEFAULT 7,`next_send` date NULL,`last_sent` datetime NULL,`sends` int unsigned NOT NULL DEFAULT 0,`status` varchar(20) NOT NULL DEFAULT 'open',`paid_on` date NULL,`notes` text NULL,`created` datetime NOT NULL,`modified` datetime NULL,PRIMARY KEY (`id`),KEY `idx_status_next` (`status`,`next_send`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();
  // Failed Service Hub logins, per IP and username (v1.12.0).
  $db->setQuery("CREATE TABLE IF NOT EXISTS `#__supportplans_login_attempts` (`id` int unsigned NOT NULL AUTO_INCREMENT,`ip` varchar(45) NOT NULL DEFAULT '',`username` varchar(150) NOT NULL DEFAULT '',`attempted` datetime NOT NULL,PRIMARY KEY (`id`),KEY `idx_ip` (`ip`,`attempted`),KEY `idx_username` (`username`,`attempted`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")->execute();

  // Upgrade safety for installations coming from any older release: every column the
  // current version uses is added when missing. Columns are added without AFTER, so the
  // order in which old installations lack them does not matter.
  $columns=[
   '#__supportplans_serviceplans'=>[
    'billing_mode'=>"varchar(20) NOT NULL DEFAULT 'prepaid'",'hourly_rate'=>'decimal(10,2) NOT NULL DEFAULT 0.00','subscription_months'=>'int unsigned NOT NULL DEFAULT 1',
    'total_minutes'=>'int unsigned NOT NULL DEFAULT 0','total_cost'=>'decimal(10,2) NOT NULL DEFAULT 0.00','min_minutes'=>'int unsigned NOT NULL DEFAULT 30','step_minutes'=>'int unsigned NOT NULL DEFAULT 5',
    'description'=>'text NULL','pdf_title'=>"varchar(255) NOT NULL DEFAULT ''",'pdf_section_title'=>"varchar(255) NOT NULL DEFAULT ''",'pdf_work_title'=>"varchar(255) NOT NULL DEFAULT ''",'pdf_footer_title'=>"varchar(255) NOT NULL DEFAULT ''",
    'published'=>'tinyint NOT NULL DEFAULT 1','modified'=>'datetime NULL',
   ],
   '#__supportplans_plans'=>[
    'client_id'=>'int unsigned NOT NULL DEFAULT 0',
    'share_otp'=>'tinyint NOT NULL DEFAULT 0','share_expires'=>'datetime NULL','share_emails'=>"varchar(1000) NOT NULL DEFAULT ''",
    'sequence_no'=>'int unsigned NOT NULL DEFAULT 0','user_id'=>'int unsigned NOT NULL DEFAULT 0','customer_name'=>"varchar(190) NOT NULL DEFAULT ''",'supported_websites'=>"varchar(500) NOT NULL DEFAULT ''",'form_number'=>"varchar(80) NOT NULL DEFAULT ''",
    'service_plan_id'=>'int unsigned NOT NULL DEFAULT 0','billing_mode'=>"varchar(20) NOT NULL DEFAULT 'prepaid'",'subscription_months'=>'int unsigned NOT NULL DEFAULT 1',
    'min_minutes'=>'int unsigned NOT NULL DEFAULT 30','step_minutes'=>'int unsigned NOT NULL DEFAULT 5','plan_description'=>'text NULL','vat_rate'=>'decimal(5,2) NOT NULL DEFAULT 24.00','status'=>"varchar(20) NOT NULL DEFAULT 'active'",'share_token'=>"varchar(100) NOT NULL DEFAULT ''",
   ],
   '#__supportplans_entries'=>[
    'description'=>'text NULL','actual_minutes'=>'int unsigned NOT NULL DEFAULT 0','billable_minutes'=>'int unsigned NOT NULL DEFAULT 0','cost'=>'decimal(10,2) NOT NULL DEFAULT 0.00',
   ],
   '#__supportplans_offer_services'=>[
    'kind'=>"varchar(20) NOT NULL DEFAULT 'service'",'page_break'=>'tinyint NOT NULL DEFAULT 0','space_before'=>'smallint NOT NULL DEFAULT 5','lists'=>'mediumtext NULL',
   ],
   '#__supportplans_offer_items'=>[
    'kind'=>"varchar(20) NOT NULL DEFAULT 'service'",'page_break'=>'tinyint NOT NULL DEFAULT 0','space_before'=>'smallint NOT NULL DEFAULT 5','lists'=>'mediumtext NULL',
   ],
   '#__supportplans_offer_templates'=>[
    'variables'=>'mediumtext NULL','show_header'=>'tinyint NOT NULL DEFAULT 1','header_text'=>"varchar(255) NOT NULL DEFAULT ''",'header_logo'=>'smallint NOT NULL DEFAULT 28','header_gap'=>'smallint NOT NULL DEFAULT 6',
    'pricing_break'=>'tinyint NOT NULL DEFAULT 0','pricing_space'=>'smallint NOT NULL DEFAULT 5','terms_break'=>'tinyint NOT NULL DEFAULT 0','terms_space'=>'smallint NOT NULL DEFAULT 5','intro_title'=>"varchar(255) NOT NULL DEFAULT ''",'intro_body'=>'mediumtext NULL','intro_lists'=>'mediumtext NULL',
   ],
   // v1.23.1: page layout of the document sections of the structure proposals.
   '#__supportplans_structures'=>[
    'client_id'=>'int unsigned NOT NULL DEFAULT 0',
    'share_otp'=>'tinyint NOT NULL DEFAULT 0','share_expires'=>'datetime NULL','share_emails'=>"varchar(1000) NOT NULL DEFAULT ''",
    'intro_break'=>'tinyint NOT NULL DEFAULT 0','intro_space'=>'smallint NOT NULL DEFAULT 5','sitemap_break'=>'tinyint NOT NULL DEFAULT 0','sitemap_space'=>'smallint NOT NULL DEFAULT 8',
    'share_token'=>"varchar(100) NOT NULL DEFAULT ''",
    'content_break'=>'tinyint NOT NULL DEFAULT 1','content_space'=>'smallint NOT NULL DEFAULT 8','outro_break'=>'tinyint NOT NULL DEFAULT 0','outro_space'=>'smallint NOT NULL DEFAULT 8',
   ],
   '#__supportplans_catalog'=>['expired_text'=>'mediumtext NULL','name_en'=>"varchar(255) NOT NULL DEFAULT ''",'expired_text_en'=>'mediumtext NULL'],
   '#__supportplans_clients'=>['salutation'=>"varchar(190) NOT NULL DEFAULT ''",'nameday'=>"varchar(20) NOT NULL DEFAULT ''",'lang'=>"varchar(5) NOT NULL DEFAULT 'el'"],
   '#__supportplans_site_updates'=>['notify'=>'tinyint NOT NULL DEFAULT 1','notified'=>'datetime NULL'],
   '#__supportplans_update_rounds'=>['update_date'=>'date NULL'],
   '#__supportplans_notify_campaigns'=>['card_image'=>"varchar(500) NOT NULL DEFAULT ''",'send_at'=>'datetime NULL','subject_en'=>"varchar(255) NOT NULL DEFAULT ''",'body_en'=>'mediumtext NULL'],
   '#__supportplans_offer_sends'=>['doc_type'=>"varchar(20) NOT NULL DEFAULT 'offer'",'link_otp'=>'tinyint NOT NULL DEFAULT 0','link_expires'=>'datetime NULL'],
   '#__supportplans_notify_messages'=>['service_ids'=>"varchar(1000) NOT NULL DEFAULT ''",'manual'=>'tinyint(1) NOT NULL DEFAULT 0'],
   '#__supportplans_renewals'=>['old_status'=>"varchar(20) NOT NULL DEFAULT 'active'",'complimentary'=>'tinyint NOT NULL DEFAULT 0'],
   '#__supportplans_offers'=>[
    'client_id'=>'int unsigned NOT NULL DEFAULT 0',
    'share_otp'=>'tinyint NOT NULL DEFAULT 0','share_expires'=>'datetime NULL','share_emails'=>"varchar(1000) NOT NULL DEFAULT ''",
    'variables'=>'mediumtext NULL','show_header'=>'tinyint NOT NULL DEFAULT 1','header_text'=>"varchar(255) NOT NULL DEFAULT ''",'header_logo'=>'smallint NOT NULL DEFAULT 28','header_gap'=>'smallint NOT NULL DEFAULT 6',
    'pricing_break'=>'tinyint NOT NULL DEFAULT 0','pricing_space'=>'smallint NOT NULL DEFAULT 5','terms_break'=>'tinyint NOT NULL DEFAULT 0','terms_space'=>'smallint NOT NULL DEFAULT 5','intro_title'=>"varchar(255) NOT NULL DEFAULT ''",'intro_body'=>'mediumtext NULL','intro_lists'=>'mediumtext NULL',
    'share_token'=>"varchar(100) NOT NULL DEFAULT ''",
   ],
  ];
  foreach($columns as $table=>$defs){
   $existing=$db->getTableColumns($table,false);
   foreach($defs as $name=>$definition){
    if(!isset($existing[$name])){
     $db->setQuery('ALTER TABLE '.$db->quoteName($table).' ADD '.$db->quoteName($name).' '.$definition)->execute();
     // v1.8.0 "Υπηρεσίες / Περιγραφές": rows without price that never go into the price table are descriptions.
     if($name==='kind') $db->setQuery('UPDATE '.$db->quoteName($table)." SET `kind`='description' WHERE `in_table`=0 AND `price`=0")->execute();
    }
   }
  }
  // Very old releases stored the request date as DATE; free text such as "Ιούνιος 2025" is allowed now.
  $entryCols=$db->getTableColumns('#__supportplans_entries',true); // column => type
  if(isset($entryCols['request_date']) && stripos((string)$entryCols['request_date'],'varchar')===false){
   $db->setQuery("ALTER TABLE `#__supportplans_entries` MODIFY `request_date` varchar(100) NOT NULL")->execute();
  }
  // Very old releases created plans.plan_type as varchar(20): longer plan names and custom
  // package titles failed with "Data too long for column 'plan_type'".
  $planCols=$db->getTableColumns('#__supportplans_plans',false); // full definitions: Type = "varchar(20)"
  if(isset($planCols['plan_type']) && preg_match('/varchar\((\d+)\)/i',(string)($planCols['plan_type']->Type??''),$m) && (int)$m[1]<190){
   $db->setQuery("ALTER TABLE `#__supportplans_plans` MODIFY `plan_type` varchar(190) NOT NULL DEFAULT ''")->execute();
  }
  // Fill sensible values into rows that predate these columns (safe to run on every install/update).
  $db->setQuery("UPDATE `#__supportplans_plans` SET `sequence_no`=`id` WHERE `sequence_no`=0")->execute();
  $db->setQuery("UPDATE `#__supportplans_plans` p JOIN `#__supportplans_serviceplans` s ON s.`name`=p.`plan_type` SET p.`service_plan_id`=s.`id` WHERE p.`service_plan_id`=0")->execute();
  $db->setQuery("UPDATE `#__supportplans_serviceplans` SET `hourly_rate`=ROUND((`total_cost`/(`total_minutes`/60)),2) WHERE `billing_mode`='prepaid' AND `hourly_rate`=0 AND `total_minutes`>0")->execute();

  // v1.13.0: reminders of v1.12.0 (one per service, ref renewal:{service}:{expiry}:{day}) become
  // markers, so updating does not send them again.
  $db->setQuery("INSERT IGNORE INTO `#__supportplans_notify_sent` (`service_id`,`expiry_date`,`offset_days`,`message_id`,`created`)
   SELECT CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(`ref`,':',2),':',-1) AS UNSIGNED), SUBSTRING_INDEX(SUBSTRING_INDEX(`ref`,':',3),':',-1),
          CAST(SUBSTRING_INDEX(`ref`,':',-1) AS SIGNED), `id`, `created`
   FROM `#__supportplans_notify_messages` WHERE `ref` LIKE 'renewal:%' AND `status` IN ('queued','sending','sent')")->execute();
  $this->resetOldRenewalTexts($db);
  $this->migrateGreeting($db);
  $this->dedupeSiteUpdates($db);
  // v1.14.0: clients no longer have a phone number.
  if(isset($db->getTableColumns('#__supportplans_clients',false)['phone'])) $db->setQuery('ALTER TABLE `#__supportplans_clients` DROP COLUMN `phone`')->execute();

  // No default service plans are created or restored.
  // Existing user-created/renamed plans remain untouched during updates.
  return true;
 }

 /**
  * Copies a bundled system plugin into /plugins/system and registers it in #__extensions.
  * Uses plain PHP file functions and only the #__extensions columns that exist, so it
  * works on Joomla 6 without the backward-compatibility plugin.
  */
 // Copies the stylesheets, scripts and images again with readable permissions. A failed
 // earlier update rolls back the media files it created, and some hosts copy them unreadable,
 // which leaves the Service Hub without any styling.
 private function syncMedia($parent): void
 {
  try{
   $src=rtrim((string)$parent->getParent()->getPath('source'),'/').'/media';
   $dst=JPATH_ROOT.'/media/com_supportplans';
   if(!is_dir($src)) return;
   $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST);
   if(!is_dir($dst)) @mkdir($dst,0755,true);
   @chmod($dst,0755);
   foreach($it as $file){
    $target=$dst.'/'.substr($file->getPathname(),strlen($src)+1);
    if($file->isDir()){ if(!is_dir($target)) @mkdir($target,0755,true); @chmod($target,0755); continue; }
    if(!is_file($target) || filesize($target)!==$file->getSize() || md5_file($target)!==md5_file($file->getPathname())) @copy($file->getPathname(),$target);
    @chmod($target,0644);
   }
  }catch(\Throwable $e){
   Factory::getApplication()->enqueueMessage('Dashboard: media files could not be refreshed ('.$e->getMessage().').','warning');
  }
 }
 // v1.9.0: the price section and the terms of templates/offers become entries of the library
 // ("Τιμές" block and a description) placed in the items, so they can be moved anywhere.
 // Runs once (flag in the component params); the PDF output of existing offers stays the same.
 private function migrateOfferBlocks(): void
 {
  try{
   $db=Factory::getContainer()->get('DatabaseDriver');
   $q=$db->getQuery(true)->select($db->quoteName(['extension_id','params']))->from($db->quoteName('#__extensions'))
    ->where($db->quoteName('type').'='.$db->quote('component'))->where($db->quoteName('element').'='.$db->quote('com_supportplans'));
   $ext=$db->setQuery($q)->loadObject();
   if(!$ext) return;
   $params=json_decode((string)$ext->params,true); if(!is_array($params)) $params=[];
   if(!empty($params['offer_blocks_v190'])) return;
   $now=Factory::getDate()->toSql();
   $defaultPricing='Αξία Έργου – Τρόπος Πληρωμής';
   $library=[]; // signature => service id
   $nextOrdering=(int)$db->setQuery('SELECT COALESCE(MAX(`ordering`),0) FROM '.$db->quoteName('#__supportplans_offer_services'))->loadResult();
   $entry=function(string $kind,string $title,string $body,int $break,int $space,string $name) use ($db,$now,&$library,&$nextOrdering): int {
    $sig=md5($kind.'|'.$title.'|'.$body.'|'.$break.'|'.$space);
    if(isset($library[$sig])) return $library[$sig];
    $row=(object)['kind'=>$kind,'name'=>$name,'section_title'=>$title,'table_label'=>'','body'=>$body,'lists'=>'[]','price'=>0,
     'show_description'=>1,'in_table'=>0,'page_break'=>$break,'space_before'=>$space,'published'=>1,'ordering'=>++$nextOrdering,'created'=>$now,'modified'=>$now];
    $db->insertObject('#__supportplans_offer_services',$row,'id');
    return $library[$sig]=(int)$row->id;
   };
   $db->transactionStart();
   // Templates: append the two entries to the selected items.
   foreach($db->setQuery('SELECT * FROM '.$db->quoteName('#__supportplans_offer_templates'))->loadObjectList() as $t){
    $items=json_decode((string)$t->items,true); if(!is_array($items)) $items=[];
    $title=trim((string)$t->pricing_title)?:$defaultPricing;
    $items[]=['service_id'=>$entry('pricing',$title,(string)$t->payment_text,(int)$t->pricing_break,(int)$t->pricing_space,'Τιμές – '.$t->name),'show_description'=>1,'in_table'=>0];
    if(trim((string)$t->terms_body)!==''){
     $items[]=['service_id'=>$entry('description',trim((string)$t->terms_title)?:'Όροι Προσφοράς',(string)$t->terms_body,(int)$t->terms_break,(int)$t->terms_space,'Όροι – '.$t->name),'show_description'=>1,'in_table'=>0];
    }
    $db->setQuery('UPDATE '.$db->quoteName('#__supportplans_offer_templates').' SET `items`='.$db->quote(json_encode($items)).",`payment_text`='',`terms_body`='' WHERE `id`=".(int)$t->id)->execute();
   }
   // Offers: the same two sections as items at the end (where the PDF printed them).
   foreach($db->setQuery('SELECT * FROM '.$db->quoteName('#__supportplans_offers'))->loadObjectList() as $o){
    $order=(int)$db->setQuery('SELECT COALESCE(MAX(`ordering`),0) FROM '.$db->quoteName('#__supportplans_offer_items').' WHERE `offer_id`='.(int)$o->id)->loadResult();
    $base=['offer_id'=>(int)$o->id,'service_id'=>0,'show_description'=>1,'in_table'=>0,'table_label'=>'','lists'=>'[]','price'=>0,'discount'=>0];
    $item=(object)($base+['kind'=>'pricing','ordering'=>++$order,'page_break'=>(int)$o->pricing_break,'space_before'=>(int)$o->pricing_space,
     'section_title'=>trim((string)$o->pricing_title)?:$defaultPricing,'body'=>(string)$o->payment_text]);
    $db->insertObject('#__supportplans_offer_items',$item);
    if(trim((string)$o->terms_body)!==''){
     $item=(object)($base+['kind'=>'description','ordering'=>++$order,'page_break'=>(int)$o->terms_break,'space_before'=>(int)$o->terms_space,
      'section_title'=>trim((string)$o->terms_title)?:'Όροι Προσφοράς','body'=>(string)$o->terms_body]);
     $db->insertObject('#__supportplans_offer_items',$item);
    }
    $db->setQuery('UPDATE '.$db->quoteName('#__supportplans_offers')." SET `payment_text`='',`terms_body`='' WHERE `id`=".(int)$o->id)->execute();
   }
   $params['offer_blocks_v190']=1;
   $db->setQuery('UPDATE '.$db->quoteName('#__extensions').' SET `params`='.$db->quote(json_encode($params)).' WHERE `extension_id`='.(int)$ext->extension_id)->execute();
   $db->transactionCommit();
  }catch(\Throwable $e){
   try{ Factory::getContainer()->get('DatabaseDriver')->transactionRollback(); }catch(\Throwable $ignored){}
   Factory::getApplication()->enqueueMessage('Dashboard: οι όροι και οι τιμές των προσφορών δεν μεταφέρθηκαν στη βιβλιοθήκη ('.$e->getMessage().').','warning');
  }
 }
 // v1.27.0: "Αγαπητέ/ή {client_name}," becomes "{greeting}," (general "Αγαπητέ/ή πελάτη" or the
 // client's own salutation) in the saved email texts and in draft campaigns.
 // v1.38.3: the update history imported twice -> one row per site, item and new version
 // (keeps the one sent, else the one with a previous version, else the oldest).
 private function dedupeSiteUpdates($db): void
 {
  try {
   $t=$db->quoteName('#__supportplans_site_updates');
   $rows=$db->setQuery("SELECT id, site_id, LOWER(name) AS n, new_version, old_version, notified FROM $t ORDER BY id")->loadObjectList();
   $best=[];$drop=[];
   foreach($rows as $u){$k=$u->site_id.'|'.$u->n.'|'.$u->new_version;$sc=[$u->notified?1:0,(string)$u->old_version!==''?1:0,-(int)$u->id];
    if(!isset($best[$k])){$best[$k]=[$u,$sc];continue;}
    if($sc>$best[$k][1]){$drop[]=(int)$best[$k][0]->id;$best[$k]=[$u,$sc];}else{$drop[]=(int)$u->id;}}
   foreach(array_chunk($drop,500) as $ids){$db->setQuery("DELETE FROM $t WHERE id IN (".implode(',',$ids).")")->execute();}
  } catch (\Throwable $e) {
  }
 }

 private function migrateGreeting($db): void
 {
  try{
   $q=$db->getQuery(true)->select($db->quoteName(['extension_id','params']))->from($db->quoteName('#__extensions'))
    ->where($db->quoteName('type').'='.$db->quote('component'))->where($db->quoteName('element').'='.$db->quote('com_supportplans'));
   $ext=$db->setQuery($q)->loadObject();
   if($ext){
    $params=json_decode((string)$ext->params,true);
    if(is_array($params)){
     $changed=false;
     foreach(['notify_renewal_body','notify_report_body'] as $k){
      if(isset($params[$k]) && strpos((string)$params[$k],'Αγαπητέ/ή {client_name}')!==false){ $params[$k]=str_replace('Αγαπητέ/ή {client_name}','{greeting}',(string)$params[$k]); $changed=true; }
     }
     if($changed) $db->setQuery('UPDATE '.$db->quoteName('#__extensions').' SET `params`='.$db->quote(json_encode($params,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).' WHERE `extension_id`='.(int)$ext->extension_id)->execute();
    }
   }
   $db->setQuery("UPDATE ".$db->quoteName('#__supportplans_notify_campaigns')." SET `body`=REPLACE(`body`,'Αγαπητέ/ή {client_name}','{greeting}') WHERE `status`='draft'")->execute();
  }catch(\Throwable $e){}
 }
 // v1.13.0: the v1.12.0 default renewal texts are replaced by the new defaults (grouped services,
 // net prices with VAT, wording before/on/after expiry). Texts the user changed are kept.
 private function resetOldRenewalTexts($db): void
 {
  try{
   $q=$db->getQuery(true)->select($db->quoteName(['extension_id','params']))->from($db->quoteName('#__extensions'))
    ->where($db->quoteName('type').'='.$db->quote('component'))->where($db->quoteName('element').'='.$db->quote('com_supportplans'));
   $ext=$db->setQuery($q)->loadObject();
   if(!$ext) return;
   $params=json_decode((string)$ext->params,true); if(!is_array($params)) return;
   $old=[
    'notify_renewal_subject'=>'Υπενθύμιση ανανέωσης: {service} {label}',
    'notify_renewal_body'=>"Αγαπητέ/ή {client_name},\n\nΣας ενημερώνουμε ότι η υπηρεσία **{service}** {label} {expiry_phrase} (**{expiry_date}**).\n\n{price_line}\n\nΓια να μη διακοπεί η λειτουργία της, απαντήστε σε αυτό το email ή επικοινωνήστε μαζί μας ώστε να προχωρήσουμε στην ανανέωση.\n\nΜε εκτίμηση,\n{company}",
   ];
   $changed=false;
   foreach($old as $k=>$v){ if(isset($params[$k]) && str_replace("\r\n","\n",(string)$params[$k])===$v){ unset($params[$k]); $changed=true; } }
   if($changed) $db->setQuery('UPDATE '.$db->quoteName('#__extensions').' SET `params`='.$db->quote(json_encode($params,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).' WHERE `extension_id`='.(int)$ext->extension_id)->execute();
  }catch(\Throwable $e){}
 }
 private function installSystemPlugin(string $element,string $name,string $description): void
 {
  $this->installPlugin('system',$element,$name,$description);
 }
 /** Copies a bundled plugin folder (with sub-folders, e.g. language) to /plugins/$group and registers it. */
 private function installPlugin(string $group,string $element,string $name,string $description): void
 {
  try{
   $src=JPATH_ADMINISTRATOR.'/components/com_supportplans/plugins/'.$group.'/'.$element;
   $dst=JPATH_PLUGINS.'/'.$group.'/'.$element;
   if(!is_dir($src)) return;
   if(!is_dir($dst) && !@mkdir($dst,0755,true) && !is_dir($dst)) throw new \RuntimeException('Cannot create '.$dst);
   $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST);
   foreach($it as $file){
    $target=$dst.'/'.substr($file->getPathname(),strlen($src)+1);
    if($file->isDir()){ if(!is_dir($target) && !@mkdir($target,0755,true) && !is_dir($target)) throw new \RuntimeException('Cannot create '.$target); continue; }
    if(!@copy($file->getPathname(),$target)) throw new \RuntimeException('Cannot copy '.basename($target).' to '.$dst);
    @chmod($target,0644);
    if(function_exists('opcache_invalidate')) @opcache_invalidate($target,true);
   }

   $db=Factory::getContainer()->get('DatabaseDriver');
   $q=$db->getQuery(true)->select('extension_id')->from($db->quoteName('#__extensions'))
     ->where($db->quoteName('type').'='.$db->quote('plugin'))
     ->where($db->quoteName('folder').'='.$db->quote($group))
     ->where($db->quoteName('element').'='.$db->quote($element));
   $id=(int)$db->setQuery($q)->loadResult();
   $version='1.0.0';
   $xml=@simplexml_load_file($dst.'/'.$element.'.xml');
   if($xml && isset($xml->version)) $version=(string)$xml->version;
   $cache=json_encode(['name'=>$name,'type'=>'plugin','version'=>$version,'group'=>$group,'description'=>$description],JSON_UNESCAPED_SLASHES);
   if(!$id){
    $row=['name'=>$name,'type'=>'plugin','element'=>$element,'folder'=>$group,'client_id'=>0,'enabled'=>1,'access'=>1,'protected'=>0,'locked'=>0,
      'manifest_cache'=>$cache,'params'=>'{}','custom_data'=>'','system_data'=>'{}','ordering'=>0,'state'=>0,'package_id'=>0,'changelogurl'=>'','note'=>''];
    // Column sets differ between Joomla versions (e.g. system_data was removed in Joomla 6).
    $row=array_intersect_key($row,$db->getTableColumns('#__extensions',false));
    $obj=(object)$row;
    $db->insertObject('#__extensions',$obj);
   }else{
    $q=$db->getQuery(true)->update($db->quoteName('#__extensions'))
      ->set($db->quoteName('enabled').'=1')
      ->set($db->quoteName('name').'='.$db->quote($name))
      ->set($db->quoteName('manifest_cache').'='.$db->quote($cache))
      ->where($db->quoteName('extension_id').'='.$id);
    $db->setQuery($q)->execute();
   }
   try{Factory::getApplication()->getCache('com_plugins')->clean();}catch(\Throwable $e){}
  }catch(\Throwable $e){
   try{Factory::getApplication()->enqueueMessage('Dashboard: δεν ήταν δυνατή η εγκατάσταση του plugin '.$element.' ('.$e->getMessage().').','warning');}catch(\Throwable $ignored){}
  }
 }
}
