-- 2026-11-15: Sanitize chatbot_rules and settings table hotline references
UPDATE `chatbot_rules`
SET `reply` = REPLACE(REPLACE(`reply`, '16335', 'Online Helpdesk (9 AM – 10 PM)'), 'info@mknet.com', 'support@mknet.lovestoblog.com')
WHERE `reply` LIKE '%16335%' OR `reply` LIKE '%info@mknet.com%';

UPDATE `settings`
SET `hotline` = 'Online Helpdesk (9 AM – 10 PM)'
WHERE `hotline` LIKE '%16335%' OR `hotline` LIKE '%09678%';
