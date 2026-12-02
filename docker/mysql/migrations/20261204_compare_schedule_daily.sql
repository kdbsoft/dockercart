-- Similarity index: use the scheduler's `daily` preset instead of a raw cron
-- string.
--
-- The task was seeded with `0 4 * * *`, which works but reads as gibberish in
-- the admin: the module form and System → Scheduler offer presets
-- (DockercartScheduler::SCHEDULES), so an existing install showed "0 4 * * *"
-- where every other task shows "Daily". Normalise it (and make sure the task is
-- enabled, an index that never rebuilds leaves the block on the slow live path).
--
-- Idempotent: `make migrate` re-runs every *.sql file.
UPDATE `oc_dockercart_scheduler_task`
SET `cron_schedule` = 'daily',
    `cron_enabled`  = 1,
    `date_modified` = NOW()
WHERE `task_type` = 'dockercart_similar_index'
  AND (`cron_schedule` = '0 4 * * *' OR `cron_schedule` = '');
