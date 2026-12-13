<?php
/**
 * Products: list, search, quick edit of price, stock and status.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Modules\Products;

use StoreCockpit\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

final class Module extends BaseModule {

	public function id(): string {
		return 'products';
	}

	public function title(): string {
		return __( 'Products', 'storecockpit' );
	}

	public function description(): string {
		return __( 'Find products and change price, stock and visibility without leaving the list.', 'storecockpit' );
	}

	public function icon(): string {
		return 'tag';
	}

	public function nav(): array {
		return array(
			array(
				'label'     => __( 'Products', 'storecockpit' ),
				'route'     => '/products',
				'icon'      => 'tag',
				'component' => 'products/list',
				'children'  => array(
					array(
						'label' => __( 'All products', 'storecockpit' ),
						'route' => '/products',
						'icon'  => 'tag',
					),
					array(
						'label' => __( 'Add product', 'storecockpit' ),
						'route' => '/products/new',
						'icon'  => 'plus',
					),
					array(
						'label' => __( 'Category', 'storecockpit' ),
						'route' => '/products/categories',
						'icon'  => 'folder',
					),
					array(
						'label' => __( 'Brand', 'storecockpit' ),
						'route' => '/products/brands',
						'icon'  => 'award',
					),
				),
			),
		);
	}

	public function strings(): array {
		return array(
			'productsSearch'  => __( 'Search by name or SKU', 'storecockpit' ),
			'productsEmpty'   => __( 'No products found.', 'storecockpit' ),
			'stockAll'        => __( 'All', 'storecockpit' ),
			'stockIn'         => __( 'In stock', 'storecockpit' ),
			'stockLow'        => __( 'Low stock', 'storecockpit' ),
			'stockOut'        => __( 'Out of stock', 'storecockpit' ),
			'stockBackorder'  => __( 'On backorder', 'storecockpit' ),
			'priceRegular'    => __( 'Price', 'storecockpit' ),
			'priceSale'       => __( 'Sale', 'storecockpit' ),
			'priceAddSale'    => __( '+ Sale price', 'storecockpit' ),
			'priceNone'       => __( 'No price', 'storecockpit' ),
			'qtyLabel'        => __( 'Stock', 'storecockpit' ),
			'qtyNotTracked'   => __( 'Quantity is not tracked', 'storecockpit' ),
			'statusPublish'   => __( 'Published', 'storecockpit' ),
			'statusLabel'     => __( 'Status', 'storecockpit' ),
			'statusDraft'     => __( 'Draft', 'storecockpit' ),
			'statusPrivate'   => __( 'Private', 'storecockpit' ),
			'showVariations'  => __( 'Show variations', 'storecockpit' ),
			'hideVariations'  => __( 'Hide variations', 'storecockpit' ),
			'variablePrice'   => __( 'Prices are set on each variation.', 'storecockpit' ),
			'editSave'        => __( 'Save', 'storecockpit' ),
			'editCancel'      => __( 'Cancel', 'storecockpit' ),
			'loadMore'        => __( 'Load more', 'storecockpit' ),
			// Add product.
			'pdName'          => __( 'Product name', 'storecockpit' ),
			'pdSalePrice'     => __( 'Sale price', 'storecockpit' ),
			'pdCostPrice'     => __( 'Cost price (what you pay)', 'storecockpit' ),
			'pdCostHelp'      => __( 'Only you see this. It is used for the profit figure in Analytics.', 'storecockpit' ),
			'pdSku'           => __( 'SKU (optional)', 'storecockpit' ),
			'pdTrackStock'    => __( 'Track the quantity in stock', 'storecockpit' ),
			'pdStockQty'      => __( 'Quantity in stock', 'storecockpit' ),
			'pdStockStatus'   => __( 'Stock status', 'storecockpit' ),
			'pdStatus'        => __( 'Visibility', 'storecockpit' ),
			'pdCategories'    => __( 'Categories', 'storecockpit' ),
			'pdBrands'        => __( 'Brand', 'storecockpit' ),
			'pdNoneYet'       => __( 'None yet. Add some under Category.', 'storecockpit' ),
			'pdShortDesc'     => __( 'Short description', 'storecockpit' ),
			'pdImage'         => __( 'Product image', 'storecockpit' ),
			'pdChooseImage'   => __( 'Choose image', 'storecockpit' ),
			'pdChangeImage'   => __( 'Change image', 'storecockpit' ),
			'pdRemoveImage'   => __( 'Remove image', 'storecockpit' ),
			'pdNoMedia'       => __( 'The media library could not be opened. Reload the page and try again.', 'storecockpit' ),
			'pdIntroLite'     => __( 'Add a product: its name, price, stock, pictures and categories.', 'storecockpit' ),
			'pdAdd'           => __( 'Add product', 'storecockpit' ),
			'pdEdit'          => __( 'Edit', 'storecockpit' ),
			'pdSave'          => __( 'Save changes', 'storecockpit' ),
			'pdSaved'         => __( 'Product saved', 'storecockpit' ),
			'pdDescription'   => __( 'Description', 'storecockpit' ),
			'pdViewProduct'   => __( 'View in the shop', 'storecockpit' ),
			'pdVariableNote'  => __( 'This product has variations. Change the price and stock of each variation in the products list.', 'storecockpit' ),
			'pdGallery'       => __( 'Gallery images', 'storecockpit' ),
			'pdGalleryAdd'    => __( 'Add images', 'storecockpit' ),
			'pdGalleryHelp'   => __( 'More pictures shown under the main one. Use the arrows to change the order.', 'storecockpit' ),
			'pdMoveEarlier'   => __( 'Move earlier', 'storecockpit' ),
			'pdMoveLater'     => __( 'Move later', 'storecockpit' ),
			'pdTrash'         => __( 'Move to trash', 'storecockpit' ),
			'pdTrashTitle'    => __( 'Move this product to the trash?', 'storecockpit' ),
			'pdTrashText'     => __( 'It leaves your shop right away. You can restore it later in WooCommerce under Products, Trash.', 'storecockpit' ),
			'pdTrashed'       => __( 'Product moved to the trash', 'storecockpit' ),
			'pdPerPage'       => __( 'Products per page', 'storecockpit' ),
			'pdAdded'         => __( 'Product added', 'storecockpit' ),
			'pdAddAnother'    => __( 'Add another', 'storecockpit' ),
			'pdFullEditor'    => __( 'Open the full editor', 'storecockpit' ),
			'pdSeeAll'        => __( 'See all products', 'storecockpit' ),
			'pdNeedName'      => __( 'Enter the product name first.', 'storecockpit' ),
			// Categories and brands.
			'tmAddCategory'   => __( 'Add category', 'storecockpit' ),
			'tmAddBrand'      => __( 'Add brand', 'storecockpit' ),
			'tmEditCategory'  => __( 'Edit category', 'storecockpit' ),
			'tmEditBrand'     => __( 'Edit brand', 'storecockpit' ),
			'tmName'          => __( 'Name', 'storecockpit' ),
			'tmSlug'          => __( 'Link name (optional)', 'storecockpit' ),
			'tmSlugHelp'      => __( 'The short form used in web addresses. Leave empty to make it from the name.', 'storecockpit' ),
			'tmParent'        => __( 'Parent', 'storecockpit' ),
			'tmTopLevel'      => __( 'None (top level)', 'storecockpit' ),
			'tmDescription'   => __( 'Description (optional)', 'storecockpit' ),
			/* translators: %s: number of products */
			'tmProducts'      => __( '%s products', 'storecockpit' ),
			'tmOneProduct'    => __( '1 product', 'storecockpit' ),
			'tmEmptyCategory' => __( 'No categories yet.', 'storecockpit' ),
			'tmEmptyBrand'    => __( 'No brands yet.', 'storecockpit' ),
			'tmBrandsOff'     => __( 'Brands are not available on this store. They come with WooCommerce 9.6 or newer.', 'storecockpit' ),
			'tmDefault'       => __( 'Default', 'storecockpit' ),
			'tmDeleteTitle'   => __( 'Delete this?', 'storecockpit' ),
			'tmDeleteText'    => __( 'The products in it are not deleted. They just lose this one.', 'storecockpit' ),
			'tmDelete'        => __( 'Delete', 'storecockpit' ),
			'tmDeleted'       => __( 'Deleted', 'storecockpit' ),
			'tmSave'          => __( 'Save', 'storecockpit' ),
			'tmPerPageCat'    => __( 'Categories per page', 'storecockpit' ),
			'tmPerPageBrand'  => __( 'Brands per page', 'storecockpit' ),
			'tmPrev'          => __( 'Previous', 'storecockpit' ),
			'tmNext'          => __( 'Next', 'storecockpit' ),
			'tmPager'         => __( 'Pages', 'storecockpit' ),
			/* translators: 1: first number on the page, 2: last number on the page, 3: total entries */
			'pgShowing'       => __( 'Showing', 'storecockpit' ),
			/* translators: 1: first entry, 2: last entry, 3: total; "Showing" comes just before it */
			'pgRange'         => __( '%1$s to %2$s of %3$s entries', 'storecockpit' ),
			/* translators: 1: first entry, 2: last entry, 3: total */
			'tmRange'         => __( 'Showing %1$s to %2$s of %3$s entries', 'storecockpit' ),
			'tmEdit'          => __( 'Edit', 'storecockpit' ),
			// Variations (attributes).
		);
	}

	public function boot(): void {
		add_action(
			'rest_api_init',
			static function () {
				( new Rest() )->register_routes();
				( new Create() )->register_routes();
				( new Edit() )->register_routes();
				( new Terms() )->register_routes();
			}
		);
	}
}
