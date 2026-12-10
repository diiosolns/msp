-- V1 sanitisation for a disposable copy of a production MariaDB export.
-- Run ONLY against a scratch database restored from the export, never production.
-- Masks personal data, credentials, tokens, sessions, queued payloads and
-- encrypted blobs (they were encrypted with the production APP_KEY, which must
-- not be used outside production). Financial amounts, statuses, ids, tenant and
-- branch keys are kept so the upgrade path can be tested on realistic shapes.
SET @dev_hash = '$2y$12$Yx3h0hNfQpGm5S1m2CeVauWkXk3m3q0wVZ2yJ4qkF0b7y0YxwqL9K'; -- replaced at run time by sanitise_dump.sh

UPDATE sys_users SET name = CONCAT('User ', id), email = CONCAT('user', id, '@example.test'),
  phone = IF(phone IS NULL, NULL, CONCAT('+255700', LPAD(id, 6, '0'))), password = @dev_hash, remember_token = NULL;
UPDATE users SET name = CONCAT('User ', id), email = CONCAT('legacyuser', id, '@example.test'), password = @dev_hash, remember_token = NULL;

UPDATE client_profiles SET first_name = CONCAT('Client', id), middle_name = NULL, last_name = 'Sample',
  business_name = IF(business_name IS NULL, NULL, CONCAT('Business ', id)),
  date_of_birth = IF(date_of_birth IS NULL, NULL, '1990-01-01'),
  national_id_hash = IF(national_id_hash IS NULL, NULL, SHA2(CONCAT('nid', id), 256)),
  phone = IF(phone IS NULL, NULL, CONCAT('+255710', LPAD(id, 6, '0'))),
  alternate_phone = NULL, employer = IF(employer IS NULL, NULL, 'Employer'),
  email = IF(email IS NULL, NULL, CONCAT('client', id, '@example.test')), metadata = NULL;
UPDATE client_addresses SET street = IF(street IS NULL, NULL, 'Street'), address_line = 'Masked address';
UPDATE client_businesses SET business_name = CONCAT('Business ', id), address = 'Masked address';
UPDATE client_contacts SET full_name = CONCAT('Contact ', id), phone = CONCAT('+255720', LPAD(id, 6, '0')),
  email = IF(email IS NULL, NULL, CONCAT('contact', id, '@example.test')), address = IF(address IS NULL, NULL, 'Masked address');
UPDATE client_guarantors SET full_name = CONCAT('Guarantor ', id), phone = IF(phone IS NULL, NULL, CONCAT('+255730', LPAD(id, 6, '0'))),
  address = IF(address IS NULL, NULL, 'Masked address');
UPDATE client_employment SET employer_name = 'Employer';
UPDATE client_documents SET storage_path = CONCAT('sanitised/client-documents/', id, '.pdf');
UPDATE client_collaterals SET ownership_document_path = IF(ownership_document_path IS NULL, NULL, CONCAT('sanitised/collateral/', id, '.pdf'));
UPDATE doc_files SET storage_path = CONCAT('sanitised/doc-files/', id), original_name = CONCAT('document-', id);
UPDATE loan_application_documents SET storage_path = CONCAT('sanitised/loan-docs/', id);
UPDATE report_exports SET file_path = IF(file_path IS NULL, NULL, CONCAT('sanitised/reports/', id));
UPDATE client_kyc_events SET notes = IF(notes IS NULL, NULL, 'Masked note');

UPDATE acc_vendors SET name = CONCAT('Vendor ', id), phone = NULL, email = NULL, address = NULL;
UPDATE acc_bank_accounts SET account_number_encrypted = '', account_number_hash = SHA2(CONCAT('acct', id), 256), account_name = CONCAT('Bank account ', id);
UPDATE branch_offices SET email = IF(email IS NULL, NULL, CONCAT('branch', id, '@example.test')), phone = IF(phone IS NULL, NULL, CONCAT('+255740', LPAD(id, 6, '0')));
UPDATE tenant_institutions SET email = IF(email IS NULL, NULL, CONCAT('tenant', id, '@example.test')),
  phone = IF(phone IS NULL, NULL, CONCAT('+255750', LPAD(id, 6, '0'))), logo_path = NULL;

UPDATE tenant_integrations SET encrypted_credentials = NULL, webhook_secret_hash = NULL, configuration = NULL;
UPDATE tenant_settings SET encrypted_value = NULL;
UPDATE sys_webhook_subscriptions SET secret_encrypted = '', target_url = CONCAT('https://example.test/hook/', id);
UPDATE sys_api_clients SET secret_hash = SHA2(CONCAT('revoked', id), 256);
UPDATE pay_methods SET configuration = NULL;
UPDATE pay_transactions SET raw_metadata = NULL;
UPDATE pay_webhook_events SET payload = '{}';
UPDATE sys_webhook_deliveries SET payload = '{}';
UPDATE notif_delivery_logs SET response_payload = NULL;
UPDATE audit_logs SET ip_address = '127.0.0.1', user_agent = 'sanitised';
UPDATE audit_security_events SET ip_address = '127.0.0.1', user_agent = 'sanitised';

DELETE FROM sessions; DELETE FROM cache; DELETE FROM cache_locks; DELETE FROM sys_cache; DELETE FROM sys_cache_locks;
DELETE FROM password_reset_tokens; DELETE FROM sys_password_reset_tokens;
DELETE FROM personal_access_tokens; DELETE FROM sys_personal_access_tokens;
DELETE FROM jobs; DELETE FROM sys_jobs; DELETE FROM failed_jobs; DELETE FROM sys_failed_jobs; DELETE FROM job_batches; DELETE FROM sys_job_batches;
