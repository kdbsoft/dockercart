-- Comparison images must look sharp: the 90×90 factory default is displayed in a
-- 96–112 px tile on both comparison surfaces (block + comparison page), so the
-- stored thumbnail is upscaled and looks soft — especially on a retina screen.
--
-- 224 px is twice the largest CSS tile, which keeps the file small while staying
-- sharp. Only a store still on the old factory default is bumped — a size the
-- operator picked is left alone (and the theme form lets them change it again).
--
-- Idempotent: `make migrate` re-runs every *.sql file.
UPDATE `oc_setting`
SET `value` = '224'
WHERE `code` = 'theme_dockercart'
  AND `key` = 'theme_dockercart_image_compare_width'
  AND `value` IN ('90', '');

UPDATE `oc_setting`
SET `value` = '224'
WHERE `code` = 'theme_dockercart'
  AND `key` = 'theme_dockercart_image_compare_height'
  AND `value` IN ('90', '');
