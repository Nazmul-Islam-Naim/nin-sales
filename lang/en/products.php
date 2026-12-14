<?php

// contract: 006-product-master v1

return [
    'title' => 'Products', 'subtitle' => 'Product list, units and prices',
    'add' => 'Add product', 'categories' => 'Categories', 'brands' => 'Brands', 'manage_taxonomy' => 'Categories and brands',
    'search' => 'Search name, SKU or barcode', 'filter_category' => 'Filter by category', 'filter_brand' => 'Filter by brand', 'filter_status' => 'Filter by status',
    'all_categories' => 'All categories', 'all_brands' => 'All brands', 'all_status' => 'All statuses', 'expiry_only' => 'Expiry-tracked products only',
    'active' => 'Active', 'inactive' => 'Inactive', 'actions' => 'Actions',
    'image' => 'Image', 'sku' => 'SKU', 'name' => 'Name', 'category' => 'Category', 'brand' => 'Brand', 'base_unit' => 'Base unit',
    'wholesale' => 'Wholesale', 'mrp' => 'MRP', 'status' => 'Status', 'avg_cost' => 'Average cost', 'stock' => 'Stock', 'stock_placeholder' => '—',
    'edit' => 'Edit', 'view' => 'View', 'back' => 'Back to products', 'none' => '—',
    'empty' => 'No products yet', 'empty_text' => 'Add the first product; it will then be available in orders and purchases.', 'no_match' => 'No product matches your search',
    'expiry_tracked' => 'Expiry tracked',

    // form
    'create_title' => 'New product', 'edit_title' => 'Edit product', 'form_subtitle' => 'Name, units, prices and other details',
    'basic' => 'Basic details', 'name_en' => 'Name (English)', 'name_bn' => 'Name (Bangla)', 'sku_hint' => 'Leave empty to generate one automatically (for example P000012).',
    'select_category' => 'Choose a category', 'no_brand' => 'No brand',
    'units' => 'Units and prices', 'units_hint' => 'After the base unit you can add up to 2 larger units (for example a carton).',
    'base_unit_block' => 'Base unit', 'larger_unit' => 'Larger unit', 'unit_name' => 'Unit name', 'qty_in_base' => 'Quantity in base unit',
    'barcode' => 'Barcode', 'add_unit' => 'Add larger unit', 'remove_unit' => 'Remove this unit', 'unit_n' => 'Unit :n',
    'wholesale_warning' => 'Wholesale price is higher than MRP.', 'wholesale_confirm_title' => 'Wholesale price is above MRP',
    'wholesale_confirm_text' => 'For some units the wholesale price is higher than the MRP. Save anyway?', 'save_anyway' => 'Save anyway',
    'inventory' => 'Stock and settings', 'min_stock' => 'Minimum stock (in base unit)', 'track_expiry' => 'Track expiry', 'show_on_website' => 'Show on website',
    'is_active' => 'Product is active', 'description' => 'Description',
    'image_card' => 'Product image', 'no_image' => 'No image', 'image_file' => 'Choose image', 'image_hint' => 'JPG, PNG or WebP, up to 2 MB.',
    'image_preview' => 'New image preview', 'image_current' => 'Current image', 'remove_image' => 'Remove image', 'will_remove' => 'The image will be removed when you save.', 'undo' => 'Undo',
    'save_hint' => 'Ctrl+S also saves.', 'created' => 'Product created.', 'saved' => 'Product saved.',
    'save_failed' => 'Could not save. Fix the errors below.',

    // show
    'detail_title' => 'Product details', 'info' => 'Details', 'units_prices' => 'Units and prices', 'unit' => 'Unit', 'is_base' => 'Base',
    'price_history' => 'Price history', 'no_history' => 'No price changes yet.', 'when' => 'When', 'who' => 'By', 'old_price' => 'Before', 'new_price' => 'After',
    'cost_block' => 'Average cost', 'cost_hint' => 'Per base unit; visible only to permitted users.', 'system' => 'System',
    'deactivate' => 'Deactivate', 'reactivate' => 'Reactivate', 'delete' => 'Delete',
    'deactivate_title' => 'Deactivate :name', 'deactivate_text' => 'An inactive product no longer appears in order and purchase pickers, but its history stays.',
    'delete_title' => 'Delete :name?', 'delete_text' => 'A product can be deleted only if it has no transactions. Otherwise deactivate it.',
    'deactivated' => 'Product deactivated.', 'reactivated' => 'Product reactivated.', 'deleted' => 'Product deleted.',
    'description_none' => 'No description.', 'yes' => 'Yes', 'no' => 'No', 'website' => 'Shown on website', 'tracks_expiry' => 'Expiry tracking',
    'price_change_of' => ':unit unit',

    // taxonomy
    'tax_title' => 'Categories and brands', 'tax_subtitle' => 'Categories and brands used to organise products', 'tabs' => 'Sections',
    'search_categories' => 'Search categories', 'search_brands' => 'Search brands', 'empty_categories' => 'No categories yet', 'empty_brands' => 'No brands yet',
    'tax_no_match' => 'Nothing matches your search', 'add_category' => 'New category', 'edit_category' => 'Edit category', 'add_brand' => 'New brand', 'edit_brand' => 'Edit brand',
    'parent' => 'Parent category', 'no_parent' => 'No parent (top level)', 'sort_order' => 'Sort order', 'sort_hint' => 'Smaller numbers come first.', 'brand_name' => 'Brand name',
    'new' => 'Add new', 'cancel_edit' => 'Cancel edit',
    'cat_created' => 'Category created.', 'cat_saved' => 'Category saved.', 'cat_deleted' => 'Category deleted.',
    'brand_created' => 'Brand created.', 'brand_saved' => 'Brand saved.', 'brand_deleted' => 'Brand deleted.',
    'delete_cat_title' => 'Delete category :name?', 'delete_brand_title' => 'Delete brand :name?', 'delete_taxonomy_text' => 'It cannot be deleted while it has products or child categories.',

    // validation attribute names
    'f_sku' => 'SKU', 'f_name_en' => 'English name', 'f_name_bn' => 'Bangla name', 'f_category_id' => 'category', 'f_brand_id' => 'brand',
    'f_min_stock' => 'minimum stock', 'f_description' => 'description', 'f_image' => 'image', 'f_unit_name' => 'unit name', 'f_qty_in_base' => 'quantity in base unit',
    'f_mrp' => 'MRP', 'f_wholesale_price' => 'wholesale price', 'f_barcode' => 'barcode', 'f_sort_order' => 'sort order', 'f_parent_id' => 'parent', 'f_brand_name' => 'brand name',

    // rule/validation messages thrown by the domain layer (lang keys)
    'errors' => [
        'barcode_taken' => 'This barcode is already used by ":name".',
        'barcode_dup' => 'The same barcode cannot be used twice in one product.',
        'sku_taken' => 'This SKU is already used by ":name".',
        'base_unit_one' => 'Exactly one unit must be the base unit.',
        'base_unit_qty' => 'The base unit quantity must be 1.',
        'unit_qty' => 'A larger unit quantity must be more than 1.',
        'unit_count' => 'A product can have 1 to 3 units.',
        'unit_name_dup' => 'Unit names must be different within a product.',
        'product_used' => 'This product has transactions, so it cannot be deleted. You can deactivate it.',
        'unit_used' => 'This unit is used in transactions, so it cannot be removed or have its quantity changed.',
        'category_cycle' => 'A category cannot become a child of its own descendant.',
        'category_in_use' => 'This category has products or child categories, so it cannot be deleted.',
        'brand_in_use' => 'This brand has products, so it cannot be deleted.',
    ],
];
