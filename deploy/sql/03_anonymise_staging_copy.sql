-- =====================================================================
-- Anonymise a STAGING COPY of the RightAlly database.
--
-- NEVER run this on production. It overwrites names, emails, phones,
-- addresses, buyer and seller details, tax ids and bank details with fake
-- values, while keeping ids, amounts, dates, statuses and the sponsor tree,
-- so the assistant can be tested on realistic numbers with no real people.
--
--   mariadb -u root -p apphomerockone_staging < 03_anonymise_staging_copy.sql
-- =====================================================================

-- Safety check: refuse to run on a database whose name does not contain "staging".
SET @db := DATABASE();
SELECT IF(@db LIKE '%staging%', 'ok', 'REFUSING: database name must contain "staging"') AS safety_check;
-- Stop here if the line above did not say ok.
SET @guard := IF(@db LIKE '%staging%', 1, (SELECT 1 UNION SELECT 2));

START TRANSACTION;

UPDATE member SET
    name = CONCAT('Agent', id),
    last_name = 'Test',
    email = CONCAT('agent', id, '@example.test'),
    secondary_email = NULL,
    couple_email = NULL,
    phone = CONCAT('555', LPAD(id, 7, '0')),
    address = CONCAT(id, ' Test Street'),
    ssn = NULL, ein = NULL, w9_details = NULL, w9_id = NULL,
    beneficiary_name = NULL, beneficiary_contact_info = NULL, beneficiary_address = NULL,
    password = 'disabled', secure_password = 'disabled', token_value = NULL,
    latitude = NULL, longitude = NULL;

UPDATE member_profile SET
    address = NULL, tax_no = NULL, aadhar_no = NULL, bank_ac_no = '', bank_name = '', bank_ifsc = '',
    routing_number = NULL, account_holder = NULL, ssn = NULL, ein = NULL, ssn_id = NULL,
    date_of_birth = NULL, nominee_name = 'NA', nominee_add = 'NA', nominee_phone = '', paypal = NULL,
    bank_account_1099 = NULL, latitude = NULL, longitude = NULL;

UPDATE orders SET
    buyer_name = CONCAT('Buyer ', id), buyer_phone = NULL, buyer_email = NULL, buyer_address = NULL,
    seller_name = CONCAT('Seller ', id), coop_name = NULL,
    email_id = CONCAT('agent', COALESCE(userid, 0), '@example.test'),
    name = CONCAT('Agent', COALESCE(userid, 0), ' Test'),
    secondary_email = NULL, split_agent_email = NULL,
    property_sold = CONCAT(id, ' Sample Avenue'),
    brokermint_apikey = NULL;

UPDATE tmp_orders SET email_id = NULL, name = NULL, property_sold = CONCAT(id, ' Sample Avenue'),
    res_data = NULL, brokermint_apikey = NULL;

UPDATE agent_leads SET first_name = 'Lead', last_name = CONCAT('Test', id),
    email = CONCAT('lead', id, '@example.test'), phone = CONCAT('555', LPAD(id, 7, '0')),
    message = NULL, ip_address = NULL, user_agent = NULL;

UPDATE customer_details SET email = CONCAT('cust', id, '@example.test'), name = CONCAT('Customer ', id),
    line1 = NULL, line2 = NULL, customer_card_id = NULL;
UPDATE customer_invoices SET email = CONCAT('cust', id, '@example.test'), name = CONCAT('Customer ', id),
    line1 = NULL, line2 = NULL, account_name = NULL;
UPDATE invoice SET email_id = CONCAT('inv', id, '@example.test'), name = CONCAT('Customer ', id),
    phone = NULL, address = NULL, bill_to_address = NULL, ship_to_address = NULL;
UPDATE transaction SET name = CONCAT('Payer ', id), email_id = NULL, phone = '', password = NULL, w9_details = NULL;
UPDATE staffs SET name = CONCAT('Staff ', id), email = CONCAT('staff', id, '@example.test'), phone = '',
    address = '', bank_detail = NULL, pan = NULL, aadhar = NULL;
UPDATE admin SET email = CONCAT('admin', id, '@example.test'), phone = '', alt_phone = NULL, address = '';
UPDATE contact_form SET name = 'Contact', email = CONCAT('contact', id, '@example.test'), message = '';
UPDATE feedback SET name = 'Feedback', phonenumber = '', email = 'fb@example.test';
UPDATE chat_messages SET message = '[removed]';
UPDATE inbox SET from_email = 'from@example.test', to_email = 'to@example.test', message = NULL;
UPDATE user_cards SET card_id = NULL, card_last4 = '0000';
UPDATE reseller_payment_setting SET stripe_public_key = NULL, stripe_secret_key = NULL;
UPDATE zoom_meeting SET api = '', secret_key = '';
DELETE FROM sso_login_tokens;
DELETE FROM admin_remember_tokens;
DELETE FROM forgot_password_otp;
DELETE FROM api_keys;

COMMIT;
