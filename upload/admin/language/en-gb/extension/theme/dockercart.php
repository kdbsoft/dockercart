<?php
// Heading
$_['heading_title']                    = 'Store Theme DockerCart';

// Text
$_['text_extension']                   = 'Add-ons';
$_['text_success']                     = 'Success: You have modified Store Theme DockerCart settings!';
$_['text_edit']                        = 'Edit Store Theme DockerCart';
$_['text_general']                     = 'General';
$_['text_product']                     = 'Products';
$_['text_image']                       = 'Images';

// Entry
$_['entry_directory']                  = 'Theme Directory';
$_['entry_status']                     = 'Status';
$_['entry_product_limit']              = 'Default Items Per Page';
$_['entry_product_description_length'] = 'List Description Limit';
$_['entry_image_category']             = 'Category Image Size';
$_['entry_image_product']              = 'Product Image List Size';
$_['entry_image_additional']           = 'Additional Product Image Size';
$_['entry_image_related']              = 'Related Product Image Size';
$_['entry_image_compare']              = 'Comparison Image Size';
$_['entry_image_cart']                 = 'Cart Image Size';
$_['entry_image_resize_mode']          = 'Image Resize Mode';
$_['entry_image_webp_status']           = 'Convert cache images to WebP';
$_['entry_image_webp_quality']          = 'WebP quality (1-100)';
$_['entry_width']                      = 'Width';
$_['entry_height']                     = 'Height';

// Image resize mode options
$_['text_resize_contain']              = 'Contain (fit in box, add background)';
$_['text_resize_cover']                = 'Cover (fill and crop from center)';
$_['text_resize_hybrid']               = 'Hybrid (auto-detect: contain or cover per image)';
// Subtitle

$_['text_edit_subtitle'] = 'Configure extension settings and options';



// Help
$_['help_directory']                   = 'DockerCart should use the "dockercart" directory. Change this only if you are intentionally using a custom theme directory.';
$_['help_product_limit']               = 'Determines how many catalog items are shown per page (products, categories, etc)';
$_['help_product_description_length']  = 'In list view, short description character limit (categories, specials, etc)';
$_['help_image_resize_mode']           = 'Smart mode: detects products on a plain, light, tinted or transparent background and fits them whole (padding matches the backdrop), never crops or upscales images smaller than the target, and uses a focus-aware cover crop for scene photos only when at least 70% of the frame remains; otherwise it fits the whole image instead of heavy cropping.';
$_['help_image_resize_mode_options']   = '<strong>Contain</strong> — fits the image inside the box and adds a white/transparent background.<br><strong>Cover</strong> — fills the frame completely and crops the excess from the center. No white bars; the image is as close to the original as possible.<br><strong>Hybrid</strong> — smart mode: keeps products on a plain, light or transparent backdrop whole with matching padding, never upscales small images, and uses a focus-aware cover crop for scene photos only when cropping is moderate (at least 70% of the image remains); otherwise it fits the whole image without heavy cropping.';
$_['help_image_webp_status']            = 'When enabled, resized files in image/cache are generated as WebP if server GD supports it.';
$_['help_image_webp_quality']           = 'Compression quality for generated WebP cache files. Default: 90%.';
$_['help_image_compare']                = 'Used by both the comparison block on the product page and the comparison page. The image is shown in a 96–112 px tile, so keep this at roughly twice the tile size (224 is the default) for a sharp retina screen.';

// Error
$_['error_permission']                 = 'Warning: You do not have permission to modify Store Theme DockerCart!';
$_['error_limit']                      = 'Product Limit required!';
$_['error_image_product']              = 'Product List Size dimensions required!';
$_['error_image_category']             = 'Category List Size dimensions required!';
$_['error_image_additional']           = 'Additional Product Image Size dimensions required!';
$_['error_image_related']              = 'Related Product Image Size dimensions required!';
$_['error_image_compare']              = 'Compare Image Size dimensions required!';
$_['error_image_cart']                 = 'Cart Image Size dimensions required!';
$_['error_webp_quality']                = 'WebP quality must be between 1 and 100!';
$_['text_status_card'] = 'Module Status';
