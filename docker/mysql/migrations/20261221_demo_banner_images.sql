-- Demo seed banners: wide electronics category hero and matching artwork.
-- The category hero is a wide (4.8:1) banner slot resized to 1920x400; the old
-- demo value pointed at a 4:3 product gallery photo, which could not fill the
-- header without heavy cropping. The new image is sized for the slot.
-- Banner 11's portrait artwork moves from the untracked catalog/dockercart
-- folder into the tracked demo-seed folder; the replacement file is 2:3 for
-- the 600x900 listing banner card.
-- Idempotent: rows already updated are left untouched.

UPDATE `oc_category`
SET `background_image` = 'catalog/demo/demo-seed/banners/category-electronics-hero.jpg'
WHERE `category_id` = 101
	AND `background_image` = 'catalog/demo/demo-seed/products/electronics/apple-iphone-15-pro-2.jpg';

UPDATE `oc_banner_image`
SET `image` = 'catalog/demo/demo-seed/banners/electronics-collection.jpg'
WHERE `image` = 'catalog/dockercart/banners/electronics-collection.jpg';
