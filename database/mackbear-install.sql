-- Mackbear Loyalty: ilk kurulum. Yalnızca boş bir veritabanına aktarın.
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

create table `branches` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(100) not null, `slug` varchar(120) not null, `address` varchar(255) null, `qr_token` varchar(64) not null, `is_active` tinyint(1) not null default '1', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `branches` add unique `branches_slug_unique`(`slug`);

alter table `branches` add unique `branches_qr_token_unique`(`qr_token`);

create table `users` (`id` bigint unsigned not null auto_increment primary key, `name` varchar(160) not null, `first_name` varchar(80) not null, `last_name` varchar(80) not null, `username` varchar(40) not null, `phone` varchar(20) null, `email` varchar(255) null, `email_verified_at` timestamp null, `password` varchar(255) not null, `role` varchar(20) not null default 'customer', `branch_id` bigint unsigned null, `stamps` int unsigned not null default '0', `is_active` tinyint(1) not null default '1', `auth_version` int unsigned not null default '1', `privacy_accepted_at` timestamp null, `remember_token` varchar(100) null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `users` add constraint `users_branch_id_foreign` foreign key (`branch_id`) references `branches` (`id`);

alter table `users` add unique `users_username_unique`(`username`);

alter table `users` add unique `users_phone_unique`(`phone`);

alter table `users` add unique `users_email_unique`(`email`);

alter table `users` add index `users_role_index`(`role`);

create table `password_reset_tokens` (`email` varchar(255) not null, `token` varchar(255) not null, `created_at` timestamp null, primary key (`email`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

create table `sessions` (`id` varchar(255) not null, `user_id` bigint unsigned null, `ip_address` varchar(45) null, `user_agent` text null, `payload` longtext not null, `last_activity` int not null, primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `sessions` add index `sessions_user_id_index`(`user_id`);

alter table `sessions` add index `sessions_last_activity_index`(`last_activity`);

create table `cache` (`key` varchar(255) not null, `value` mediumtext not null, `expiration` bigint not null, primary key (`key`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `cache` add index `cache_expiration_index`(`expiration`);

create table `cache_locks` (`key` varchar(255) not null, `owner` varchar(255) not null, `expiration` bigint not null, primary key (`key`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `cache_locks` add index `cache_locks_expiration_index`(`expiration`);

create table `jobs` (`id` bigint unsigned not null auto_increment primary key, `queue` varchar(255) not null, `payload` longtext not null, `attempts` smallint unsigned not null, `reserved_at` int unsigned null, `available_at` int unsigned not null, `created_at` int unsigned not null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `jobs` add index `jobs_queue_index`(`queue`);

create table `job_batches` (`id` varchar(255) not null, `name` varchar(255) not null, `total_jobs` int not null, `pending_jobs` int not null, `failed_jobs` int not null, `failed_job_ids` longtext not null, `options` mediumtext null, `cancelled_at` int null, `created_at` int not null, `finished_at` int null, primary key (`id`)) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

create table `failed_jobs` (`id` bigint unsigned not null auto_increment primary key, `uuid` varchar(255) not null, `connection` varchar(255) not null, `queue` varchar(255) not null, `payload` longtext not null, `exception` longtext not null, `failed_at` timestamp not null default CURRENT_TIMESTAMP) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `failed_jobs` add index `failed_jobs_connection_queue_failed_at_index`(`connection`, `queue`, `failed_at`);

alter table `failed_jobs` add unique `failed_jobs_uuid_unique`(`uuid`);

create table `loyalty_settings` (`id` bigint unsigned not null auto_increment primary key, `stamp_goal` int unsigned not null default '10', `reward_name` varchar(120) not null default '1 ücretsiz içecek', `request_ttl_minutes` int unsigned not null default '5', `cooldown_seconds` int unsigned not null default '60', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

create table `loyalty_requests` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `branch_id` bigint unsigned not null, `type` varchar(20) not null, `status` varchar(20) not null default 'pending', `pending_user_id` bigint unsigned null, `stamp_cost` int unsigned not null default '1', `reward_name` varchar(120) null, `handled_by` bigint unsigned null, `reason` varchar(255) null, `expires_at` datetime not null, `resolved_at` datetime null, `seen_at` datetime null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `loyalty_requests` add constraint `loyalty_requests_user_id_foreign` foreign key (`user_id`) references `users` (`id`);

alter table `loyalty_requests` add constraint `loyalty_requests_branch_id_foreign` foreign key (`branch_id`) references `branches` (`id`);

alter table `loyalty_requests` add constraint `loyalty_requests_handled_by_foreign` foreign key (`handled_by`) references `users` (`id`);

alter table `loyalty_requests` add index `loyalty_requests_branch_id_status_index`(`branch_id`, `status`);

alter table `loyalty_requests` add index `loyalty_requests_user_id_status_index`(`user_id`, `status`);

alter table `loyalty_requests` add unique `loyalty_requests_pending_user_id_unique`(`pending_user_id`);

create table `loyalty_transactions` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `branch_id` bigint unsigned null, `actor_id` bigint unsigned not null, `loyalty_request_id` bigint unsigned null, `reversed_transaction_id` bigint unsigned null, `type` varchar(20) not null, `amount` int not null, `balance_after` int unsigned not null, `description` varchar(255) not null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `loyalty_transactions` add constraint `loyalty_transactions_user_id_foreign` foreign key (`user_id`) references `users` (`id`);

alter table `loyalty_transactions` add constraint `loyalty_transactions_branch_id_foreign` foreign key (`branch_id`) references `branches` (`id`);

alter table `loyalty_transactions` add constraint `loyalty_transactions_actor_id_foreign` foreign key (`actor_id`) references `users` (`id`);

alter table `loyalty_transactions` add constraint `loyalty_transactions_loyalty_request_id_foreign` foreign key (`loyalty_request_id`) references `loyalty_requests` (`id`);

alter table `loyalty_transactions` add constraint `loyalty_transactions_reversed_transaction_id_foreign` foreign key (`reversed_transaction_id`) references `loyalty_transactions` (`id`);

alter table `loyalty_transactions` add index `loyalty_transactions_branch_id_created_at_index`(`branch_id`, `created_at`);

alter table `loyalty_transactions` add index `loyalty_transactions_user_id_created_at_index`(`user_id`, `created_at`);

alter table `loyalty_transactions` add unique `loyalty_transactions_loyalty_request_id_unique`(`loyalty_request_id`);

alter table `loyalty_transactions` add unique `loyalty_transactions_reversed_transaction_id_unique`(`reversed_transaction_id`);

create table `audit_logs` (`id` bigint unsigned not null auto_increment primary key, `actor_id` bigint unsigned null, `action` varchar(100) not null, `description` varchar(500) not null, `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `audit_logs` add constraint `audit_logs_actor_id_foreign` foreign key (`actor_id`) references `users` (`id`);

alter table `branches` add `phone` varchar(30) null;

alter table `branches` add `instagram` varchar(30) null;

alter table `branches` add `working_hours` varchar(120) null;

alter table `branches` add `website` varchar(255) null;

select `id` from `branches` order by `id` asc limit 1;

alter table `branches` add `stamp_goal` int unsigned null;

alter table `branches` add `reward_name` varchar(120) null;

alter table `branches` add `request_ttl_minutes` int unsigned null;

alter table `branches` add `cooldown_seconds` int unsigned null;

alter table `audit_logs` add `branch_id` bigint unsigned null;

alter table `audit_logs` add constraint `audit_logs_branch_id_foreign` foreign key (`branch_id`) references `branches` (`id`);

create table `branch_stamps` (`id` bigint unsigned not null auto_increment primary key, `user_id` bigint unsigned not null, `branch_id` bigint unsigned not null, `stamps` int unsigned not null default '0', `created_at` timestamp null, `updated_at` timestamp null) default character set utf8mb4 collate 'utf8mb4_unicode_ci';

alter table `branch_stamps` add constraint `branch_stamps_user_id_foreign` foreign key (`user_id`) references `users` (`id`);

alter table `branch_stamps` add constraint `branch_stamps_branch_id_foreign` foreign key (`branch_id`) references `branches` (`id`);

alter table `branch_stamps` add unique `branch_stamps_user_id_branch_id_unique`(`user_id`, `branch_id`);

alter table `users` add `default_branch_id` bigint unsigned null;

alter table `users` add constraint `users_default_branch_id_foreign` foreign key (`default_branch_id`) references `branches` (`id`) on delete set null;

alter table `loyalty_settings` add `starting_stamps` int unsigned not null default '2';

CREATE TABLE `migrations` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`) VALUES ('0001_01_01_000000_create_users_table', 1);
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('0001_01_01_000001_create_cache_table', 1);
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('0001_01_01_000002_create_jobs_table', 1);
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_27_000000_create_loyalty_tables', 1);
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_27_000001_add_contact_details_to_branches', 1);
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_28_133118_assign_unscoped_admins_to_first_branch', 1);
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_28_133927_add_branch_loyalty_and_restore_main_admin', 1);
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_28_134935_add_default_branch_id_to_users_table', 1);
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_28_152220_create_initial_staff_accounts', 1);
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_28_160559_unify_loyalty_cards_across_branches', 1);
INSERT INTO `migrations` (`migration`, `batch`) VALUES ('2026_12_28_193940_add_starting_stamps_to_loyalty_settings_table', 1);

INSERT INTO `loyalty_settings` (`id`, `stamp_goal`, `starting_stamps`, `reward_name`, `request_ttl_minutes`, `cooldown_seconds`, `created_at`, `updated_at`) VALUES (1, 10, 2, '1 ücretsiz içecek', 5, 60, '2026-12-28 19:40:25', '2026-12-28 19:40:25');
INSERT INTO `branches` (`name`, `slug`, `address`, `phone`, `instagram`, `working_hours`, `website`, `qr_token`, `is_active`, `created_at`, `updated_at`) VALUES ('Serdivan', 'serdivan', 'Kemalpaşa, Bağlar Cd. 96/1, Serdivan / Sakarya', '+90 554 744 11 45', 'mackbearcoffee', NULL, 'https://www.mackbearcoffee.com/', '9566414cb3487071d3468236b7de9e7f', 1, '2026-12-28 19:40:25', '2026-12-28 19:40:25');
INSERT INTO `branches` (`name`, `slug`, `address`, `phone`, `instagram`, `working_hours`, `website`, `qr_token`, `is_active`, `created_at`, `updated_at`) VALUES ('Çark', 'cark', 'Cumhuriyet, Hüseyinrahmi Sok. No:8, Adapazarı / Sakarya', '+90 545 879 06 71', 'mackbearcoffee', 'Her gün 07:00 – 23:30', 'https://www.mackbearcoffee.com/', '15d5fbfdc783c93e674d712c92e3ad53', 1, '2026-12-28 19:40:25', '2026-12-28 19:40:25');

INSERT INTO `users` (`name`, `first_name`, `last_name`, `username`, `password`, `role`, `branch_id`, `is_active`, `auth_version`, `created_at`, `updated_at`) VALUES ('Mackbear Yönetici', 'Mackbear', 'Yönetici', 'baesdigital', '$2y$12$IljTNT4wdbgDB6FOZkm86.opicLmUqlaFs4dWFrfVHcQe/CMCnLqq', 'admin', NULL, 1, 1, '2026-12-28 19:40:25', '2026-12-28 19:40:25');
INSERT INTO `users` (`name`, `first_name`, `last_name`, `username`, `password`, `role`, `branch_id`, `is_active`, `auth_version`, `created_at`, `updated_at`) SELECT 'Serdivan Yönetici', 'Serdivan', 'Yönetici', 'serdivan.yonetici', '$2y$12$aSofSr.cT809er9MFnRMyeT3vHfu/R1O2Vask9CAuqY7UAfO7NMo2', 'admin', `id`, 1, 1, '2026-12-28 19:40:25', '2026-12-28 19:40:25' FROM `branches` WHERE `slug` = 'serdivan';
INSERT INTO `users` (`name`, `first_name`, `last_name`, `username`, `password`, `role`, `branch_id`, `is_active`, `auth_version`, `created_at`, `updated_at`) SELECT 'Serdivan Kasiyer', 'Serdivan', 'Kasiyer', 'serdivan.kasiyer', '$2y$12$aSofSr.cT809er9MFnRMyeT3vHfu/R1O2Vask9CAuqY7UAfO7NMo2', 'cashier', `id`, 1, 1, '2026-12-28 19:40:25', '2026-12-28 19:40:25' FROM `branches` WHERE `slug` = 'serdivan';
INSERT INTO `users` (`name`, `first_name`, `last_name`, `username`, `password`, `role`, `branch_id`, `is_active`, `auth_version`, `created_at`, `updated_at`) SELECT 'Çark Yönetici', 'Çark', 'Yönetici', 'cark.yonetici', '$2y$12$aSofSr.cT809er9MFnRMyeT3vHfu/R1O2Vask9CAuqY7UAfO7NMo2', 'admin', `id`, 1, 1, '2026-12-28 19:40:25', '2026-12-28 19:40:25' FROM `branches` WHERE `slug` = 'cark';
INSERT INTO `users` (`name`, `first_name`, `last_name`, `username`, `password`, `role`, `branch_id`, `is_active`, `auth_version`, `created_at`, `updated_at`) SELECT 'Çark Kasiyer', 'Çark', 'Kasiyer', 'cark.kasiyer', '$2y$12$aSofSr.cT809er9MFnRMyeT3vHfu/R1O2Vask9CAuqY7UAfO7NMo2', 'cashier', `id`, 1, 1, '2026-12-28 19:40:25', '2026-12-28 19:40:25' FROM `branches` WHERE `slug` = 'cark';

SET FOREIGN_KEY_CHECKS=1;
