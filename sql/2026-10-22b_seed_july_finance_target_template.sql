-- Seed a reusable template from the active July 2026 target plans.
START TRANSACTION;

INSERT INTO fin_target_month_template (template_name, source_month, notes, is_active, created_by)
SELECT 'Target Keuangan Acuan Juli 2026', '2026-07',
       'Snapshot target aktif Juli 2026: target harian dan target bulanan untuk template berulang.', 1, NULL
WHERE NOT EXISTS (
  SELECT 1 FROM fin_target_month_template
  WHERE template_name = 'Target Keuangan Acuan Juli 2026' AND source_month = '2026-07'
);

SET @july_target_template_id := (
  SELECT id FROM fin_target_month_template
  WHERE template_name = 'Target Keuangan Acuan Juli 2026' AND source_month = '2026-07'
  ORDER BY id LIMIT 1
);

INSERT IGNORE INTO fin_target_month_template_plan (
  template_id, source_plan_id, target_scope, source_day, target_name, division_id,
  company_account_id, status, bonus_gate_mode, min_bonus_score, bonus_pool_amount,
  bonus_percent_of_profit, notes
)
SELECT @july_target_template_id, p.id, p.target_scope,
       CASE WHEN p.target_scope = 'DAILY' THEN DAY(COALESCE(p.target_date, p.date_start)) ELSE 0 END,
       p.target_name, p.division_id, p.company_account_id,
       CASE WHEN p.status IN ('ACTIVE','LOCKED') THEN p.status ELSE 'DRAFT' END,
       p.bonus_gate_mode, p.min_bonus_score, p.bonus_pool_amount, p.bonus_percent_of_profit, p.notes
FROM fin_target_plan p
WHERE p.target_scope IN ('DAILY','MONTHLY')
  AND p.status <> 'VOID'
  AND p.date_start <= '2026-07-31'
  AND p.date_end >= '2026-07-01'
  AND EXISTS (SELECT 1 FROM fin_target_plan_line l WHERE l.target_plan_id = p.id);

INSERT IGNORE INTO fin_target_month_template_line (
  template_plan_id, metric_group, metric_code, metric_label, metric_unit, metric_scope,
  comparator, target_value, minimum_value, maximum_value, warning_value,
  weight_percent, is_required, notes
)
SELECT tp.id, l.metric_group, l.metric_code, l.metric_label, mc.metric_unit,
       COALESCE(mc.metric_scope, 'COMPANY'), l.comparator, l.target_value,
       l.minimum_value, l.maximum_value, l.warning_value, l.weight_percent,
       l.is_required, l.notes
FROM fin_target_month_template_plan tp
JOIN fin_target_plan_line l ON l.target_plan_id = tp.source_plan_id
LEFT JOIN fin_metric_catalog mc ON mc.metric_code = l.metric_code
WHERE tp.template_id = @july_target_template_id;

INSERT IGNORE INTO pay_bonus_target_template_link (
  rule_id, template_id, target_scope, target_name, division_id
)
SELECT r.id, @july_target_template_id, p.target_scope, p.target_name, p.division_id
FROM pay_bonus_rule r
JOIN fin_target_plan p ON p.id = r.linked_target_plan_id AND p.target_scope = 'MONTHLY'
JOIN fin_target_month_template_plan tp ON tp.template_id = @july_target_template_id AND tp.source_plan_id = p.id
WHERE r.is_active = 1;

INSERT IGNORE INTO pay_bonus_target_template_link (
  rule_id, template_id, target_scope, target_name, division_id
)
SELECT r.id, @july_target_template_id, p.target_scope, p.target_name, p.division_id
FROM pay_bonus_rule r
JOIN fin_target_plan p ON p.id = r.daily_target_plan_id AND p.target_scope = 'DAILY'
JOIN fin_target_month_template_plan tp ON tp.template_id = @july_target_template_id AND tp.source_plan_id = p.id
WHERE r.is_active = 1;

INSERT IGNORE INTO pay_bonus_target_template_link (
  rule_id, template_id, target_scope, target_name, division_id
)
SELECT r.id, @july_target_template_id, 'DAILY', daily_tp.target_name, daily_tp.division_id
FROM pay_bonus_rule r
JOIN fin_target_plan monthly_source ON monthly_source.id = r.linked_target_plan_id
JOIN fin_target_month_template_plan monthly_tp
  ON monthly_tp.template_id = @july_target_template_id AND monthly_tp.source_plan_id = monthly_source.id
JOIN (
  SELECT MIN(id) AS id, target_name, division_id
  FROM fin_target_month_template_plan
  WHERE template_id = @july_target_template_id AND target_scope = 'DAILY'
  GROUP BY target_name, division_id, company_account_id
  HAVING (
    SELECT COUNT(*) FROM (
      SELECT target_name, division_id, company_account_id
      FROM fin_target_month_template_plan
      WHERE template_id = @july_target_template_id AND target_scope = 'DAILY'
      GROUP BY target_name, division_id, company_account_id
    ) AS daily_series
  ) = 1
) AS daily_pick ON 1 = 1
JOIN fin_target_month_template_plan daily_tp ON daily_tp.id = daily_pick.id
WHERE r.is_active = 1
  AND r.daily_target_plan_id IS NULL;

COMMIT;

SELECT t.template_name, t.source_month,
       COUNT(DISTINCT CASE WHEN p.target_scope = 'DAILY' THEN p.id END) AS daily_patterns,
       COUNT(DISTINCT CASE WHEN p.target_scope = 'MONTHLY' THEN p.id END) AS monthly_patterns,
       COUNT(DISTINCT b.rule_id) AS linked_bonus_rules
FROM fin_target_month_template t
LEFT JOIN fin_target_month_template_plan p ON p.template_id = t.id
LEFT JOIN pay_bonus_target_template_link b ON b.template_id = t.id
WHERE t.id = @july_target_template_id
GROUP BY t.id;
