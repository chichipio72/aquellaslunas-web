UPDATE web_push_notification_types
SET title_template = 'La Luna sale pronto'
WHERE notification_type = 'moonrise'
  AND title_template = 'La Luna sale en {lead_minutes} minutos';
