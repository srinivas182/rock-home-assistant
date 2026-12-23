-- =====================================================================
-- HomeRock AI assistant: read-only views over the RightAlly database.
--
-- Run as a MariaDB admin user AFTER 01_schema_and_users.sql:
--   RIGHTALLY_DB=apphomerockone envsubst < 02_readonly_views.sql | mariadb -u root -p
--
-- Rules these views follow:
--   * No credentials, government ids, bank, card, token or session columns.
--     They are simply not selected, so the assistant cannot reach them.
--   * Text amounts become DECIMAL, Unix timestamps become DATETIME.
--   * Reversed rows (reversal_status = 1) are excluded, as on the dashboards.
--   * Every agent-owned row exposes agent_id (= member.id as text) so the
--     assistant can limit an agent to their own rows.
--   * SQL SECURITY DEFINER: the ai_ro user needs SELECT on the views only,
--     never on the RightAlly tables.
--   * The existing database is not altered.
-- =====================================================================

USE homerock_ai;

-- Agents ---------------------------------------------------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_agents AS
SELECT
    CAST(m.id AS CHAR(32))                                   AS agent_id,
    CONCAT('RA', LPAD(m.id, 6, '0'))                         AS agent_code,
    m.name                                                   AS first_name,
    m.last_name                                              AS last_name,
    m.email                                                  AS email,
    m.phone                                                  AS phone,
    m.status                                                 AS status,
    m.`rank`                                                 AS agent_rank,
    m.agent_type                                             AS agent_type,
    m.role                                                   AS member_role,
    m.membership_plan                                        AS plan_id,
    m.signup_package                                         AS signup_package,
    CAST(m.sponsor AS CHAR(32))                              AS sponsor_id,
    NULLIF(m.co_sponsor, '0')                                AS co_sponsor_id,
    m.team_name                                              AS team_name,
    m.team_type                                              AS team_type,
    m.office_location                                        AS office_location,
    m.is_recruiter                                           AS is_recruiter,
    m.hide_recruiters                                        AS hide_recruiters,
    m.total_downline                                         AS total_downline,
    m.join_time                                              AS joined_at,
    m.activate_time                                          AS activated_at,
    m.deactivated_at                                         AS deactivated_at,
    m.anniversary_date                                       AS anniversary_date,
    m.license_expiry                                         AS license_expiry,
    m.cap_start_date                                         AS cap_start_date,
    m.cap_expiry_date                                        AS cap_expiry_date,
    m.capped_at                                              AS capped_at,
    m.transaction_paid_so_far                                AS cap_paid_so_far,
    m.post_cap_paid_so_far                                   AS post_cap_paid_so_far,
    m.after_all_capping_amount                               AS after_cap_amount,
    m.total_earning                                          AS total_earning,
    m.paid_so_far                                            AS paid_so_far,
    m.is_trial                                               AS is_trial,
    m.trial_end_date                                         AS trial_end_date
FROM ${RIGHTALLY_DB}.member m;

-- Transactions (closed deals synced from Brokermint) ------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_transactions AS
SELECT
    o.id                                                     AS transaction_id,
    o.order_id                                               AS order_code,
    CAST(o.userid AS CHAR(32))                               AS agent_id,
    o.closing_date                                           AS closing_date,
    CAST(NULLIF(REPLACE(REPLACE(o.property_price, ',', ''), '$', ''), '') AS DECIMAL(14,2)) AS property_price,
    CAST(NULLIF(REPLACE(REPLACE(o.profit, ',', ''), '$', ''), '') AS DECIMAL(14,2))         AS gross_commission,
    o.transaction_type                                       AS transaction_type,
    CASE WHEN o.listing_checkbox IS NOT NULL AND o.listing_checkbox <> '' THEN 1 ELSE 0 END AS listing_side,
    CASE WHEN o.selling_checkbox IS NOT NULL AND o.selling_checkbox <> '' THEN 1 ELSE 0 END AS selling_side,
    o.city                                                   AS city,
    o.state                                                  AS state,
    o.country                                                AS country,
    o.status                                                 AS status,
    o.payout_status                                          AS payout_status,
    o.brokermint_status                                      AS brokermint_status,
    o.brokerage_transaction_fee                              AS brokerage_transaction_fee,
    CAST(NULLIF(o.admin_charges, '') AS DECIMAL(14,2))       AS admin_charges,
    o.bonus_amount                                           AS bonus_amount,
    o.dedection_amount                                       AS deduction_amount,
    o.buyer_rebate                                           AS buyer_rebate,
    o.referral_check                                         AS is_referral,
    o.is_split                                               AS is_split,
    o.buyer_name                                             AS buyer_name,
    o.seller_name                                            AS seller_name,
    o.property_sold                                          AS property_address,
    o.date                                                   AS recorded_at
FROM ${RIGHTALLY_DB}.orders o
WHERE o.reversal_status = 0;

-- Earnings (commission, revenue share by level, bonuses) --------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_earnings AS
SELECT
    e.id                                                     AS earning_id,
    CAST(e.userid AS CHAR(32))                               AS agent_id,
    e.transaction_id                                         AS transaction_ref,
    e.type                                                   AS earning_type,
    e.amount                                                 AS amount,
    e.bonus_amount                                           AS bonus_amount,
    e.dedection_amount                                       AS deduction_amount,
    e.status                                                 AS status,
    e.level                                                  AS level,
    NULLIF(e.ref_id, 'N/A')                                  AS from_agent_id,
    e.date                                                   AS earned_at,
    e.closing_date                                           AS closing_date
FROM ${RIGHTALLY_DB}.earning e
WHERE e.reversal_status = 0;

-- Cap contributions -----------------------------------------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_cap_ledger AS
SELECT
    c.id                                                     AS entry_id,
    CAST(c.userid AS CHAR(32))                               AS agent_id,
    c.transaction_id                                         AS transaction_ref,
    c.amount                                                 AS amount,
    c.type                                                   AS entry_type,
    c.closing_date                                           AS closing_date,
    c.date                                                   AS recorded_at
FROM ${RIGHTALLY_DB}.capping c
WHERE c.reversal_status = 0;

-- Deductions on transactions -----------------------------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_deductions AS
SELECT
    d.id                                                     AS deduction_id,
    CAST(d.userid AS CHAR(32))                               AS agent_id,
    d.order_id                                               AS transaction_id,
    d.order_code                                             AS order_code,
    d.deduction_type                                         AS deduction_type,
    d.amount                                                 AS amount,
    d.currency                                               AS currency,
    d.month_key                                              AS month_key,
    d.created_at                                             AS created_at
FROM ${RIGHTALLY_DB}.order_deductions d
WHERE d.reversal_status = 0;

-- Withdrawals and payouts ---------------------------------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_withdrawals AS
SELECT
    w.id                                                     AS withdrawal_id,
    CAST(w.userid AS CHAR(32))                               AS agent_id,
    w.amount                                                 AS amount,
    w.admin_charge                                           AS admin_charge,
    w.tax                                                    AS tax,
    w.net_paid                                               AS net_paid,
    w.mode                                                   AS payment_mode,
    w.status                                                 AS status,
    w.date                                                   AS requested_at,
    w.paid_date                                              AS paid_at
FROM ${RIGHTALLY_DB}.withdraw_request w;

-- Wallet balances -------------------------------------------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_wallets AS
SELECT CAST(w.userid AS CHAR(32)) AS agent_id, w.type AS wallet_type, w.balance AS balance
FROM ${RIGHTALLY_DB}.wallet w;

-- Subscription invoices (monthly fees) ---------------------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_invoices AS
SELECT
    i.id                                                     AS invoice_row_id,
    CAST(i.userid AS CHAR(32))                               AS agent_id,
    i.number                                                 AS invoice_number,
    -- As stored by the Stripe sync. Confirm on staging whether this is cents or dollars.
    CAST(NULLIF(i.amount_paid, '') AS DECIMAL(14,2))         AS amount_paid_as_stored,
    CAST(NULLIF(i.amount_to_be_paid, '') AS DECIMAL(14,2))   AS amount_due,
    i.status                                                 AS status,
    i.paid                                                   AS is_paid,
    FROM_UNIXTIME(NULLIF(i.period_start, '') + 0)            AS period_start,
    FROM_UNIXTIME(NULLIF(i.period_end, '') + 0)              AS period_end,
    FROM_UNIXTIME(NULLIF(i.paid_at, '') + 0)                 AS paid_at,
    i.date                                                   AS invoice_date
FROM ${RIGHTALLY_DB}.customer_invoices i;

-- Plans and fees ----------------------------------------------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_plans AS
SELECT
    p.id                                                     AS plan_id,
    CONVERT(p.plan_name USING utf8mb4)                       AS plan_name,
    p.joining_fee                                            AS joining_fee,
    p.monthly_recurring_fees                                 AS monthly_fee,
    p.cap_ammount                                            AS cap_amount,
    p.transaction_fee                                        AS transaction_fee,
    p.post_cap_fee                                           AS post_cap_fee,
    p.after_cap_fee                                          AS after_cap_fee,
    CONVERT(p.status USING utf8mb4)                          AS status
FROM ${RIGHTALLY_DB}.plans p;

-- Website recruiting leads ----------------------------------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_leads AS
SELECT
    l.id                                                     AS lead_id,
    l.first_name                                             AS first_name,
    l.last_name                                              AS last_name,
    l.email                                                  AS email,
    l.phone                                                  AS phone,
    l.license                                                AS licensed,
    l.location                                               AS location,
    l.source                                                 AS source,
    l.status                                                 AS status,
    l.created_at                                             AS created_at
FROM ${RIGHTALLY_DB}.agent_leads l;

-- Support tickets ---------------------------------------------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_tickets AS
SELECT
    t.id                                                     AS ticket_id,
    CAST(t.member_id AS CHAR(32))                            AS agent_id,
    t.category_id                                            AS category_id,
    t.title                                                  AS title,
    t.status                                                 AS status,
    t.created_at                                             AS created_at,
    t.updated_at                                             AS updated_at
FROM ${RIGHTALLY_DB}.tickets t;

-- Events ------------------------------------------------------------------
CREATE OR REPLACE SQL SECURITY DEFINER VIEW ai_v_events AS
SELECT
    e.id AS event_id, e.title, e.start_date, e.end_date, e.start_time, e.end_time,
    e.mode, e.location, e.office_location
FROM ${RIGHTALLY_DB}.events e;

-- Grants: the read-only user sees the views and nothing else.
GRANT SELECT ON homerock_ai.ai_v_agents       TO 'ai_ro'@'%';
GRANT SELECT ON homerock_ai.ai_v_transactions TO 'ai_ro'@'%';
GRANT SELECT ON homerock_ai.ai_v_earnings     TO 'ai_ro'@'%';
GRANT SELECT ON homerock_ai.ai_v_cap_ledger   TO 'ai_ro'@'%';
GRANT SELECT ON homerock_ai.ai_v_deductions   TO 'ai_ro'@'%';
GRANT SELECT ON homerock_ai.ai_v_withdrawals  TO 'ai_ro'@'%';
GRANT SELECT ON homerock_ai.ai_v_wallets      TO 'ai_ro'@'%';
GRANT SELECT ON homerock_ai.ai_v_invoices     TO 'ai_ro'@'%';
GRANT SELECT ON homerock_ai.ai_v_plans        TO 'ai_ro'@'%';
GRANT SELECT ON homerock_ai.ai_v_leads        TO 'ai_ro'@'%';
GRANT SELECT ON homerock_ai.ai_v_tickets      TO 'ai_ro'@'%';
GRANT SELECT ON homerock_ai.ai_v_events       TO 'ai_ro'@'%';
FLUSH PRIVILEGES;
