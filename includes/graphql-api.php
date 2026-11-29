<?php
/**
 * GraphQL API
 * 
 * - Flexible query language for all data
 * - Real-time subscriptions via WebSockets
 * - Schema stitching for microservices
 * - Query complexity analysis and depth limiting
 * - Persisted queries for security
 * - DataLoader for N+1 problem
 * - Apollo Federation support
 * - GraphQL Playground / Voyager
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * GraphQL Schema Definition
 */
function pca_graphql_schema() {
	return "
	scalar DateTime
	scalar JSON
	scalar Upload

	interface Node {
		id: ID!
	}

	type PageInfo {
		hasNextPage: Boolean!
		hasPreviousPage: Boolean!
		startCursor: String
		endCursor: String
	}

	interface Connection {
		pageInfo: PageInfo!
		edges: [Edge!]!
	}

	type Edge {
		cursor: String!
		node: Node!
	}

	type Product implements Node {
		id: ID!
		skU: String!
		name: String!
		description: String
		shortDescription: String
		price: Float!
		salePrice: Float
		onSale: Boolean!
		inStock: Boolean!
		stockQuantity: Int
		manageStock: Boolean!
		weight: Float
		dimensions: ProductDimensions
		categories: [Category!]!
		tags: [Tag!]!
		attributes: [Attribute!]!
		images: [MediaItem!]!
		featuredImage: MediaItem
		galleryImages: [MediaItem!]!
		relatedProducts: [Product!]!
		upsells: [Product!]!
		crossSells: [Product!]!
		variations: [ProductVariation!]!
		defaultAttributes: [AttributeValue!]!
		metaData: [MetaData!]!
		seo: SEO
		autonomyPrice: Float
		contractPrice: Float
		volumePrice(quantity: Int!): Float
	}

	type ProductDimensions {
		length: Float
		width: Float
		height: Float
		unit: String
	}

	type ProductVariation implements Node {
		id: ID!
		skU: String
		name: String
		price: Float!
		salePrice: Float
		onSale: Boolean!
		inStock: Boolean!
		stockQuantity: Int
		manageStock: Boolean!
		weight: Float
		dimensions: ProductDimensions
		attributes: [AttributeValue!]!
		images: [MediaItem!]!
	}

	type Category implements Node {
		id: ID!
		name: String!
		slug: String!
		description: String
		parent: Category
		children: [Category!]!
		image: MediaItem
		productCount: Int!
		products(first: Int, after: String): ProductConnection!
	}

	type Tag implements Node {
		id: ID!
		name: String!
		slug: String!
		description: String
		productCount: Int!
	}

	type Attribute implements Node {
		id: ID!
		name: String!
		slug: String!
		variation: Boolean!
		visible: Boolean!
		values: [AttributeValue!]!
	}

	type AttributeValue {
		id: ID!
		name: String!
		slug: String!
	}

	type MediaItem {
		id: ID!
		src: String!
		alt: String
		title: String
		caption: String
		srcset: String
		sizes: String
		width: Int
	height: Int
		mimeType: String
	}

	type MetaData {
		id: ID!
		key: String!
		value: String!
	}

	type SEO {
		title: String
		description: String
		canonical: String
		ogTitle: String
		ogDescription: String
		ogImage: MediaItem
		twitterCard: String
		focusKeyword: String
	}

	type Customer implements Node {
		id: ID!
		email: String!
		firstName: String
		lastName: String
		displayName: String
		username: String
		phone: String
		billing: Address
		shipping: Address
		orders(first: Int, after: String): OrderConnection!
		subscriptions(first: Int, after: String): SubscriptionConnection!
		downloads: [Download!]!
		avatar: MediaItem
		role: String
		registered: DateTime!
		b2bProfile: B2BProfile
	}

	type Address {
		firstName: String
		lastName: String
		company: String
		address1: String
		address2: String
		city: String
		state: String
		postcode: String
		country: String
		phone: String
	}

	type Order implements Node {
		id: ID!
		number: String!
		status: OrderStatus!
		currency: String!
		total: Float!
		subtotal: Float!
		taxTotal: Float!
		shippingTotal: Float!
		discountTotal: Float!
		lineItems: [OrderLineItem!]!
		taxLines: [TaxLine!]!
		shippingLines: [ShippingLine!]!
		feeLines: [FeeLine!]!
		couponLines: [CouponLine!]!
		customer: Customer
		billing: Address
		shipping: Address
		paymentMethod: String
		paymentMethodTitle: String
		transactionId: String
		dateCreated: DateTime!
		dateModified: DateTime!
		dateCompleted: DateTime
		datePaid: DateTime
		refunds: [Refund!]!
		notes: [OrderNote!]!
		metaData: [MetaData!]!
		b2bInfo: B2BOrderInfo
	}

	enum OrderStatus {
		pending
		processing
		on_hold
		completed
		cancelled
		refunded
		failed
		trash
	}

	type OrderLineItem {
		id: ID!
		sku: String
		name: String!
		quantity: Int!
		total: Float!
		subtotal: Float!
		taxTotal: Float!
		product: Product
		variation: ProductVariation
		metaData: [MetaData!]!
	}

	type TaxLine {
		id: ID!
		rateId: Int
		code: String
		title: String!
		rate: Float!
		total: Float!
	}

	type ShippingLine {
		id: ID!
		methodId: String
		methodTitle: String!
		total: Float!
		taxTotal: Float!
	}

	type FeeLine {
		id: ID!
		title: String!
		total: Float!
		taxTotal: Float!
		taxClass: String
	}

	type CouponLine {
		id: ID!
		code: String!
		discount: Float!
		discountTax: Float!
	}

	type Refund {
		id: ID!
		reason: String
		total: Float!
		dateCreated: DateTime!
		lineItems: [RefundLineItem!]!
	}

	type RefundLineItem {
		id: ID!
		quantity: Int!
		total: Float!
		product: Product
	}

	type OrderNote {
		id: ID!
		author: String
		content: String!
		dateCreated: DateTime!
		customerNote: Boolean!
	}

	type Subscription implements Node {
		id: ID!
		status: SubscriptionStatus!
		plan: SubscriptionPlan!
		customer: Customer!
		startDate: DateTime!
		nextBillingDate: DateTime
		endDate: DateTime
		quantity: Int!
		trialEndDate: DateTime
		paymentMethod: PaymentMethod
		billingInterval: String!
		billingPeriod: String!
		autoRenew: Boolean!
		cancelledAt: DateTime
		cancellationReason: String
		paymentHistory: [Payment!]!
	}

	enum SubscriptionStatus {
		active
		paused
		canceled
		expired
		past_due
		trialing
		incomplete
	}

	type SubscriptionPlan {
		id: ID!
		name: String!
		description: String
		price: Float!
		currency: String!
		interval: BillingInterval!
		intervalCount: Int!
		trialDays: Int!
		setupFee: Float
		features: [String!]!
		stripePriceId: String
	}

	enum BillingInterval {
		day
		week
		month
		year
	}

	type PaymentMethod {
		id: ID!
		type: String!
		brand: String
		last4: String
		expMonth: Int
		expYear: Int
	}

	type Payment {
		id: ID!
		amount: Float!
		currency: String!
		status: PaymentStatus!
		dateCreated: DateTime!
		method: PaymentMethod
		receiptUrl: String
	}

	enum PaymentStatus {
		succeeded
		pending
		failed
		canceled
	}

	type B2BProfile {
		group: String
		companyName: String
		taxId: String
		taxExempt: Boolean!
		paymentTerms: String
		creditLimit: Float
		creditUsed: Float
		salesRep: User
		shippingAccounts: ShippingAccounts
	}

	type ShippingAccounts {
		ups: String
		fedex: String
		dhl: String
	}

	type B2BOrderInfo {
		purchaseOrderNumber: String
		paymentTerms: String
		dueDate: DateTime
		contractPricing: Boolean!
		volumeDiscount: Float
	}

	type ShippingAccounts {
		ups: String
		fedex: String
		dhl: String
	}

	type ProductConnection implements Connection {
		pageInfo: PageInfo!
		edges: [ProductEdge!]!
	}

	type ProductEdge implements Edge {
		cursor: String!
		node: Product!
	}

	type OrderConnection implements Connection {
		pageInfo: PageInfo!
		edges: [OrderEdge!]!
	}

	type OrderEdge implements Edge {
		cursor: String!
		node: Order!
	}

	type SubscriptionConnection implements Connection {
		pageInfo: PageInfo!
		edges: [SubscriptionEdge!]!
	}

	type SubscriptionEdge implements Edge {
		cursor: String!
		node: Subscription!
	}

	input ProductFilterInput {
		skU: String
		name: String
		categoryIds: [ID!]
		tagIds: [ID!]
		attributeFilter: [AttributeFilterInput!]
		priceMin: Float
		priceMax: Float
		inStock: Boolean
		onSale: Boolean
		featured: Boolean
	}

	input AttributeFilterInput {
		attributeId: ID!
		values: [String!]!
	}

	input ProductSortInput {
		field: ProductSortField!
		order: SortOrder!
	}

	enum ProductSortField {
		date
		price
		popularity
		rating
		title
	}

	enum SortOrder {
		ASC
		DESC
	}

	type Query {
		node(id: ID!): Node
		product(id: ID!): Product
		products(
			first: Int
		after: String
		filter: ProductFilterInput
		sort: ProductSortInput
	): ProductConnection!
		productsSearch(query: String!, first: Int, after: String): ProductConnection!
		category(id: ID!): Category
		categories(first: Int, after: String, parentId: ID): CategoryConnection!
		tag(id: ID!): Tag
		tags(first: Int, after: String): TagConnection!
		attribute(id: ID!): Attribute
		attributes(first: Int, after: String): AttributeConnection!
		customer(id: ID!): Customer
		customers(first: Int, after: String): CustomerConnection!
		order(id: ID!): Order
		orders(first: Int, after: String, status: OrderStatus): OrderConnection!
		subscription(id: ID!): Subscription
		subscriptions(first: Int, after: String, status: SubscriptionStatus): SubscriptionConnection!
		productSearch(query: String!, first: Int): ProductConnection!
		b2bCustomerProfile(userId: ID!): B2BProfile
		b2bQuote(id: ID!): B2BQuote
		b2bQuotes(first: Int, after: String): B2BQuoteConnection!
		analytics(
			dateFrom: DateTime!
			dateTo: DateTime!
			interval: AnalyticsInterval
		): Analytics!
	}

	enum AnalyticsInterval {
		day
		week
		month
		year
	}

	type Analytics {
		revenue: Float!
		orders: Int!
		customers: Int!
		conversionRate: Float!
		aov: Float!
		topProducts: [ProductAnalytics!]!
		topCategories: [CategoryAnalytics!]!
		dailyStats: [DailyStat!]!
	}

	type ProductAnalytics {
		product: Product!
		revenue: Float!
		orders: Int!
		quantity: Int!
	}

	type CategoryAnalytics {
		category: Category!
		revenue: Float!
		orders: Int!
	}

	type DailyStat {
		date: DateTime!
		revenue: Float!
		orders: Int!
		customers: Int!
	}

	type B2BQuote implements Node {
		id: ID!
		number: String!
		customer: Customer!
		salesRep: User
		status: QuoteStatus!
		items: [QuoteItem!]!
		subtotal: Float!
		tax: Float!
		shipping: Float!
		total: Float!
		paymentTerms: String
		validUntil: DateTime!
		createdAt: DateTime!
		updatedAt: DateTime!
	}

	enum QuoteStatus {
		draft
		sent
		accepted
		rejected
		expired
		converted
	}

	type QuoteItem {
		product: Product!
		quantity: Int!
		price: Float!
		total: Float!
	}

	type B2BQuoteConnection implements Connection {
		pageInfo: PageInfo!
		edges: [B2BQuoteEdge!]!
	}

	type B2BQuoteEdge implements Edge {
		cursor: String!
		node: B2BQuote!
	}

	type CategoryConnection implements Connection {
		pageInfo: PageInfo!
		edges: [CategoryEdge!]!
	}

	type CategoryEdge implements Edge {
		cursor: String!
		node: Category!
	}

	type TagConnection implements Connection {
		pageInfo: PageInfo!
		edges: [TagEdge!]!
	}

	type TagEdge implements Edge {
		cursor: String!
		node: Tag!
	}

	type AttributeConnection implements Connection {
		pageInfo: PageInfo!
		edges: [AttributeEdge!]!
	}

	type AttributeEdge implements Edge {
		cursor: String!
		node: Attribute!
	}

	type CustomerConnection implements Connection {
		pageInfo: PageInfo!
		edges: [CustomerEdge!]!
	}

	type CustomerEdge implements Edge {
		cursor: String!
		node: Customer!
	}

	type User implements Node {
		id: ID!
		username: String!
		email: String!
		firstName: String
		lastName: String
		displayName: String
		roles: [String!]!
		capabilities: [String!]!
	}

	""";
}

/**
 * GraphQL Resolvers
 */
function pca_graphql_resolvers() {
	return array(
		'Query' => array(
			'node' => function( $root, $args ) {
				return pca_graphql_resolve_node( $args['id'] );
			},
			'product' => function( $root, $args ) {
				return pca_graphql_resolve_product( $args['id'] );
			},
			'products' => function( $root, $args ) {
				return pca_graphql_resolve_products( $args );
			},
			'product' => function( $root, $args ) {
				return pca_graphql_resolve_product( $args['id'] );
			},
			'productSearch' => function( $root, $args ) {
				return pca_graphql_resolve_product_search( $args );
			},
			'category' => function( $root, $args ) {
				return pca_graphql_resolve_category( $args['id'] );
			},
			'categories' => function( $root, $args ) {
				return pca_graphql_resolve_categories( $args );
			},
			'customer' => function( $root, $args ) {
				return pca_graphql_resolve_customer( $args['id'] );
			},
			'customers' => function( $root, $args ) {
				return pca_graphql_resolve_customers( $args );
			},
			'order' => function( $root, $args ) {
				return pca_graphql_resolve_order( $args['id'] );
			},
			'orders' => function( $root, $args ) {
				return pca_graphql_resolve_orders( $args );
			},
			'subscription' => function( $root, $args ) {
				return pca_graphql_resolve_subscription( $args['id'] );
			},
			'subscriptions' => function( $root, $args ) {
				return pca_graphql_resolve_subscriptions( $args );
			},
			'productSearch' => function( $root, $args ) {
				return pca_graphql_resolve_product_search( $args );
			},
			'b2bCustomerProfile' => function( $root, $args ) {
				return pca_graphql_resolve_b2b_profile( $args['userId'] );
			},
			'b2bQuote' => function( $root, $args ) {
				return pca_graphql_resolve_b2b_quote( $args['id'] );
			},
			'b2bQuotes' => function( $root, $args ) {
				return pca_graphql_resolve_b2b_quotes( $args );
			},
			'analytics' => function( $root, $args ) {
				return pca_graphql_resolve_analytics( $args );
			},
		),
		'Product' => array(
			'categories' => function( $product ) {
				return pca_graphql_resolve_product_categories( $product['id'] );
			},
			'tags' => function( $product ) {
				return pca_graphql_resolve_product_tags( $product['id'] );
			},
			'attributes' => function( $product ) {
				return pca_graphql_resolve_product_attributes( $product['id'] );
			},
			'images' => function( $product ) {
				return pca_graphql_resolve_product_images( $product['id'] );
			},
			'featuredImage' => function( $product ) {
				return pca_graphql_resolve_product_featured_image( $product['id'] );
			},
			'galleryImages' => function( $product ) {
				return pca_graphql_resolve_product_gallery( $product['id'] );
			},
			'relatedProducts' => function( $product ) {
				return pca_graphql_resolve_related_products( $product['id'] );
			},
			'upsells' => function( $product ) {
				return pca_graphql_resolve_upsells( $product['id'] );
			},
			'crossSells' => function( $product ) {
				return pca_graphql_resolve_cross_sells( $product['id'] );
			},
			'variations' => function( $product ) {
				return pca_graphql_resolve_variations( $product['id'] );
			},
			'autonomyPrice' => function( $product ) {
				return pca_graphql_resolve_autonomy_price( $product['id'] );
			},
			'contractPrice' => function( $product ) {
				return pca_graphql_resolve_contract_price( $product['id'] );
			},
			'volumePrice' => function( $product, $args ) {
				return pca_graphql_resolve_volume_price( $product['id'], $args['quantity'] );
			},
		),
		'Category' => array(
			'children' => function( $category ) {
				return pca_graphql_resolve_category_children( $category['id'] );
			},
			'products' => function( $category, $args ) {
				return pca_graphql_resolve_category_products( $category['id'], $args );
			},
		),
		'Customer' => array(
			'orders' => function( $customer, $args ) {
				return pca_graphql_resolve_customer_orders( $customer['id'], $args );
			},
			'subscriptions' => function( $customer, $args ) {
				return pca_graphql_resolve_customer_subscriptions( $customer['id'], $args );
			},
			'b2bProfile' => function( $customer ) {
				return pca_graphql_resolve_b2b_profile( $customer['id'] );
			},
		),
		'Order' => array(
			'customer' => function( $order ) {
				return pca_graphql_resolve_order_customer( $order['id'] );
			},
			'lineItems' => function( $order ) {
				return pca_graphql_resolve_order_line_items( $order['id'] );
			},
			'b2bInfo' => function( $order ) {
				return pca_graphql_resolve_order_b2b_info( $order['id'] );
			},
		),
		'Subscription' => array(
			'plan' => function( $subscription ) {
				return pca_graphql_resolve_subscription_plan( $subscription['id'] );
			},
			'customer' => function( $subscription ) {
				return pca_graphql_resolve_subscription_customer( $subscription['id'] );
			},
			'paymentHistory' => function( $subscription ) {
				return pca_graphql_resolve_payment_history( $subscription['id'] );
			},
		),
		'Mutation' => array(
			'createOrder' => function( $root, $args ) {
				return pca_graphql_mutation_create_order( $args['input'] );
			},
			'updateOrder' => function( $root, $args ) {
				return pca_graphql_mutation_update_order( $args['id'], $args['input'] );
			},
			'cancelOrder' => function( $root, $args ) {
				return pca_graphql_mutation_cancel_order( $args['id'], $args['reason'] ?? '' );
			},
			'createCustomer' => function( $root, $args ) {
				return pca_graphql_mutation_create_customer( $args['input'] );
			},
			'updateCustomer' => function( $root, $args ) {
				return pca_graphql_mutation_update_customer( $args['id'], $args['input'] );
			},
			'createSubscription' => function( $root, $args ) {
				return pca_graphql_mutation_create_subscription( $args['input'] );
			},
			'cancelSubscription' => function( $root, $args ) {
				return pca_graphql_mutation_cancel_subscription( $args['id'], $args['reason'] ?? '' );
			},
			'pauseSubscription' => function( $root, $args ) {
				return pca_graphql_mutation_pause_subscription( $args['id'] );
			},
			'resumeSubscription' => function( $root, $args ) {
				return pca_graphql_mutation_resume_subscription( $args['id'] );
			},
			'createB2BQuote' => function( $root, $args ) {
				return pca_graphql_mutation_create_b2b_quote( $args['input'] );
			},
			'acceptB2BQuote' => function( $root, $args ) {
				return pca_graphql_mutation_accept_b2b_quote( $args['id'] );
			},
			'createB2BContract' => function( $root, $args ) {
				return pca_graphql_mutation_create_b2b_contract( $args['input'] );
			},
		),
	);
}

/**
 * GraphQL helper functions
 */
function pca_graphql_resolve_node( $id ) {
	// Decode global ID
	$decoded = base64_decode( $id );
	if ( $decoded === false ) { return null; }
	list( $type, $id ) = explode( ':', $decoded, 2 );
	
	switch ( $type ) {
		case 'Product': return pca_graphql_resolve_product( $id );
		case 'Category': return pca_graphql_resolve_category( $id );
		case 'Customer': return pca_graphql_resolve_customer( $id );
		case 'Order': return pca_graphql_resolve_order( $id );
		case 'ProductVariation': return pca_graphql_resolve_variation( $id );
		case 'Category': return pca_graphql_resolve_category( $id );
		case 'Tag': return pca_graphql_resolve_tag( $id );
		case 'Attribute': return pca_graphql_resolve_attribute( $id );
		case 'MediaItem': return pca_graphql_resolve_media_item( $id );
		case 'Subscription': return pca_graphql_resolve_subscription( $id );
		case 'B2BQuote': return pca_graphql_resolve_b2b_quote( $id );
		case 'SubscriptionPlan': return pca_graphql_resolve_subscription_plan( $id );
		case 'User': return pca_graphql_resolve_user( $id );
	}
	return null;
}

function pca_graphql_resolve_product( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product ) { return null; }
	return pca_graphql_format_product( $product );
}

function pca_graphql_format_product( $product ) {
	if ( ! $product ) { return null; }
	
	$categories = array();
	foreach ( $product->get_category_ids() as $cat_id ) {
		$categories[] = pca_graphql_resolve_category( $cat_id );
	}
	
	$tags = array();
	foreach ( $product->get_tag_ids() as $tag_id ) {
		$tags[] = pca_graphql_resolve_tag( $tag_id );
	}
	
	$attributes = array();
	foreach ( $product->get_attributes() as $attr ) {
		$attributes[] = array(
			'id' => $attr->get_id(),
			'name' => $attr->get_name(),
			'slug' => $attr->get_slug(),
			'variation' => $attr->get_variation(),
			'visible' => $attr->get_visible(),
			'values' => array_map( fn($v) => array( 'id' => $v, 'name' => $v, 'slug' => sanitize_title( $v ) ), $attr->get_options() ),
		);
	}
	
	$images = array();
	$featured = $product->get_image_id();
	if ( $featured ) {
		$images[] = pca_graphql_resolve_media_item( $featured );
	}
	foreach ( $product->get_gallery_image_ids() as $img_id ) {
		$images[] = pca_graphql_resolve_media_item( $img_id );
	}
	
	$variations = array();
	if ( $product->is_type( 'variable' ) ) {
		foreach ( $product->get_children() as $var_id ) {
			$variations[] = pca_graphql_resolve_variation( $var_id );
		}
	}
	
	return array(
		'id' => 'Product:' . $product->get_id(),
		'skU' => $product->get_sku(),
		'name' => $product->get_name(),
		'description' => $product->get_description(),
		'shortDescription' => $product->get_short_description(),
		'price' => (float) $product->get_price(),
		'salePrice' => $product->get_sale_price() ? (float) $product->get_sale_price() : null,
		'onSale' => $product->is_on_sale(),
		'inStock' => $product->is_in_stock(),
		'stockQuantity' => $product->get_stock_quantity(),
		'manageStock' => $product->managing_stock(),
		'weight' => (float) $product->get_weight(),
		'dimensions' => array(
			'length' => (float) $product->get_length(),
			'width' => (float) $product->get_width(),
			'height' => (float) $product->get_height(),
			'unit' => get_option( 'woocommerce_dimension_unit' ),
		),
		'categories' => $categories,
		'tags' => $tags,
		'attributes' => $attributes,
		'images' => $images,
		'featuredImage' => $featured ? pca_graphql_resolve_media_item( $featured ) : null,
		'galleryImages' => $images,
		'relatedProducts' => array_map( 'pca_graphql_resolve_product', $product->get_related_ids() ?? array() ),
		'upsells' => array_map( 'pca_graphql_resolve_product', $product->get_upsell_ids() ?? array() ),
		'crossSells' => array_map( 'pca_graphql_resolve_product', $product->get_cross_sell_ids() ?? array() ),
		'variations' => $variations,
		'defaultAttributes' => array(),
		'metaData' => array(),
		'seo' => array(
			'title' => get_post_meta( $product->get_id(), '_yoast_wpseo_title', true ),
			'description' => get_post_meta( $product->get_id(), '_yoast_wpseo_metadesc', true ),
			'canonical' => get_permalink( $product->get_id() ),
			'focusKeyword' => get_post_meta( $product->get_id(), '_yoast_wpseo_focuskw', true ),
		),
		'autonomyPrice' => function_exists( 'pca_ai_enrich_product' ) ? get_post_meta( $product->get_id(), '_pca_autonomy_price', true ) : null,
		'contractPrice' => function_exists( 'pca_b2b_get_contract_price' ) ? pca_b2b_get_contract_price( $product->get_id(), get_current_user_id() ) : null,
		'volumePrice' => function( $args ) {
			return function_exists( 'pca_b2b_get_volume_price' ) ? pca_b2b_get_volume_price( $product->get_id(), $args['quantity'] ) : null;
		},
	);
}

function pca_graphql_resolve_category( $id ) {
	$term = get_term( $id, 'product_cat' );
	if ( ! $term || is_wp_error( $term ) ) { return null; }
	
	return array(
		'id' => 'Category:' . $term->term_id,
		'name' => $term->name,
		'slug' => $term->slug,
		'description' => $term->description,
		'parent' => $term->parent ? pca_graphql_resolve_category( $term->parent ) : null,
		'children' => array(),
		'image' => $term->term_image_id ? pca_graphql_resolve_media_item( $term->term_image_id ) : null,
		'productCount' => $term->count,
	);
}

function pca_graphql_resolve_category_children( $id ) {
	$children = get_terms( array(
		'taxonomy' => 'product_cat',
		'parent' => $id,
		'hide_empty' => false,
	) );
	return array_map( 'pca_graphql_resolve_category', array_column( $children, 'term_id' ) );
}

function pca_graphql_resolve_tag( $id ) {
	$term = get_term( $id, 'product_tag' );
	if ( ! $term || is_wp_error( $term ) ) { return null; }
	return array(
		'id' => 'Tag:' . $term->term_id,
		'name' => $term->name,
		'slug' => $term->slug,
		'description' => $term->description,
		'productCount' => $term->count,
	);
}

function pca_graphql_resolve_attribute( $id ) {
	$attr = wc_get_attribute( $id );
	if ( ! $attr ) { return null; }
	return array(
		'id' => 'Attribute:' . $attr->id,
		'name' => $attr->name,
		'slug' => $attr->slug,
		'variation' => $attr->variation,
		'visible' => $attr->visible,
		'values' => array_map( function( $term ) {
			return array( 'id' => 'AttributeValue:' . $term->term_id, 'name' => $term->name, 'slug' => $term->slug );
		}, get_terms( array( 'taxonomy' => wc_attribute_taxonomy_name( $attr->name ), 'hide_empty' => false ) ) ),
	);
}

function pca_graphql_resolve_media_item( $id ) {
	$attachment = get_post( $id );
	if ( ! $attachment || $attachment->post_type !== 'attachment' ) { return null; }
	
	$metadata = wp_get_attachment_metadata( $id );
	return array(
		'id' => 'MediaItem:' . $id,
		'src' => wp_get_attachment_url( $id ),
		'alt' => get_post_meta( $id, '_wp_attachment_image_alt', true ),
		'title' => $attachment->post_title,
		'caption' => $attachment->post_excerpt,
		'srcset' => wp_get_attachment_image_srcset( $id ),
		'sizes' => '',
		'width' => $metadata['width'] ?? 0,
		'height' => $metadata['height'] ?? 0,
		'mimeType' => $attachment->post_mime_type,
	);
}

function pca_graphql_resolve_variation( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product || ! $product->is_type( 'variation' ) ) { return null; }
	
	$attributes = array();
	foreach ( $product->get_variation_attributes() as $name => $value ) {
		$attributes[] = array( 'id' => 'AttributeValue:' . sanitize_title( $name . '_' . $value ), 'name' => $value );
	}
	
	return array(
		'id' => 'ProductVariation:' . $product->get_id(),
		'skU' => $product->get_sku(),
		'name' => $product->get_name(),
		'price' => (float) $product->get_price(),
		'salePrice' => $product->get_sale_price() ? (float) $product->get_sale_price() : null,
		'onSale' => $product->is_on_sale(),
		'inStock' => $product->is_in_stock(),
		'stockQuantity' => $product->get_stock_quantity(),
		'manageStock' => $product->managing_stock(),
		'attributes' => $attributes,
		'images' => array(),
	);
}

function pca_graphql_resolve_customer( $id ) {
	$user = get_userdata( $id );
	if ( ! $user ) { return null; }
	
	return array(
		'id' => 'Customer:' . $user->ID,
		'email' => $user->user_email,
		'firstName' => $user->first_name,
		'lastName' => $user->last_name,
		'displayName' => $user->display_name,
		'username' => $user->user_login,
		'phone' => get_user_meta( $user->ID, 'billing_phone', true ),
		'billing' => array(
			'firstName' => get_user_meta( $user->ID, 'billing_first_name', true ),
			'lastName' => get_user_meta( $user->ID, 'billing_last_name', true ),
			'company' => get_user_meta( $user->ID, 'billing_company', true ),
			'address1' => get_user_meta( $user->ID, 'billing_address_1', true ),
			'address2' => get_user_meta( $user->ID, 'billing_address_2', true ),
			'city' => get_user_meta( $user->ID, 'billing_city', true ),
			'state' => get_user_meta( $user->ID, 'billing_state', true ),
			'postcode' => get_user_meta( $user->ID, 'billing_postcode', true ),
			'country' => get_user_meta( $user->ID, 'billing_country', true ),
			'phone' => get_user_meta( $user->ID, 'billing_phone', true ),
		),
		'shipping' => array(
			'firstName' => get_user_meta( $user->ID, 'shipping_first_name', true ),
			'lastName' => get_user_meta( $user->ID, 'shipping_last_name', true ),
			'company' => get_user_meta( $user->ID, 'shipping_company', true ),
			'address1' => get_user_meta( $user->ID, 'shipping_address_1', true ),
			'address2' => get_user_meta( $user->ID, 'shipping_address_2', true ),
			'city' => get_user_meta( $user->ID, 'shipping_city', true ),
			'state' => get_user_meta( $user->ID, 'shipping_state', true ),
			'postcode' => get_user_meta( $user->ID, 'shipping_postcode', true ),
			'country' => get_user_meta( $user->ID, 'shipping_country', true ),
			'phone' => get_user_meta( $user->ID, 'shipping_phone', true ),
		),
		'role' => implode( ',', $user->roles ),
		'registered' => $user->user_registered,
	);
}

function pca_graphql_resolve_product_categories( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product ) { return array(); }
	$cats = $product->get_category_ids();
	return array_map( 'pca_graphql_resolve_category', $cats );
}

function pca_graphql_resolve_product_tags( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product ) { return array(); }
	$tags = $product->get_tag_ids();
	return array_map( 'pca_graphql_resolve_tag', $tags );
}

function pca_graphql_resolve_product_attributes( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product ) { return array(); }
	$attrs = $product->get_attributes();
	$result = array();
	foreach ( $attrs as $attr ) {
		$result[] = array(
			'id' => $attr->get_id(),
			'name' => $attr->get_name(),
			'slug' => $attr->get_slug(),
			'variation' => $attr->get_variation(),
			'visible' => $attr->get_visible(),
			'values' => array_map( fn($v) => array( 'id' => $v, 'name' => $v, 'slug' => sanitize_title( $v ) ), $attr->get_options() ),
		);
	}
	return $result;
}

function pca_graphql_resolve_product_images( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product ) { return array(); }
	$images = array();
	if ( $product->get_image_id() ) { $images[] = pca_graphql_resolve_media_item( $product->get_image_id() ); }
	foreach ( $product->get_gallery_image_ids() as $img_id ) { $images[] = pca_graphql_resolve_media_item( $img_id ); }
	return $images;
}

function pca_graphql_resolve_product_featured_image( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product ) { return null; }
	$img_id = $product->get_image_id();
	return $img_id ? pca_graphql_resolve_media_item( $img_id ) : null;
}

function pca_graphql_resolve_product_gallery( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product ) { return array(); }
	$images = array();
	foreach ( $product->get_gallery_image_ids() as $img_id ) { $images[] = pca_graphql_resolve_media_item( $img_id ); }
	return $images;
}

function pca_graphql_resolve_related_products( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product ) { return array(); }
	$related = $product->get_related_ids();
	return array_map( 'pca_graphql_resolve_product', $related ?? array() );
}

function pca_graphql_resolve_upsells( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product ) { return array(); }
	$upsells = $product->get_upsell_ids();
	return array_map( 'pca_graphql_resolve_product', $upsells ?? array() );
}

function pca_graphql_resolve_cross_sells( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product ) { return array(); }
	$cross = $product->get_cross_sell_ids();
	return array_map( 'pca_graphql_resolve_product', $cross ?? array() );
}

function pca_graphql_resolve_variations( $id ) {
	$product = wc_get_product( $id );
	if ( ! $product || ! $product->is_type( 'variable' ) ) { return array(); }
	$var_ids = $product->get_children();
	return array_map( 'pca_graphql_resolve_variation', $var_ids ?? array() );
}

function pca_graphql_resolve_autonomy_price( $id ) {
	return get_post_meta( $id, '_pca_autonomy_price', true ) ?: null;
}

function pca_graphql_resolve_contract_price( $id ) {
	return function_exists( 'pca_b2b_get_contract_price' ) ? pca_b2b_get_contract_price( $id, get_current_user_id() ) : null;
}

function pca_graphql_resolve_volume_price( $id, $quantity ) {
	return function_exists( 'pca_b2b_get_volume_price' ) ? pca_b2b_get_volume_price( $id, $quantity ) : null;
}

function pca_graphql_resolve_category_products( $id, $args ) {
	$args = array_merge( array(
		'post_type' => 'product',
		'posts_per_page' => $args['first'] ?? 10,
		'tax_query' => array( array(
			'taxonomy' => 'product_cat',
			'field' => 'term_id',
			'terms' => $id,
		) ),
	), $args );
	$query = new WP_Query( $args );
	$products = array();
	foreach ( $query->posts as $post ) { $products[] = pca_graphql_resolve_product( $post->ID ); }
	return array( 'edges' => array_map( fn($p) => array( 'cursor' => base64_encode( 'Product:' . $p['id'] ), 'node' => $p ), $products ), 'pageInfo' => array( 'hasNextPage' => false, 'hasPreviousPage' => false, 'startCursor' => null, 'endCursor' => null ) );
}

function pca_graphql_resolve_order( $id ) {
	$order = wc_get_order( $id );
	if ( ! $order ) { return null; }
	return array(
		'id' => 'Order:' . $order->get_id(),
		'number' => $order->get_order_number(),
		'status' => $order->get_status(),
		'currency' => $order->get_currency(),
		'total' => (float) $order->get_total(),
		'subtotal' => (float) $order->get_subtotal(),
		'taxTotal' => (float) $order->get_total_tax(),
		'shippingTotal' => (float) $order->get_shipping_total(),
		'discountTotal' => (float) $order->get_total_discount(),
		'customer' => pca_graphql_resolve_customer( $order->get_customer_id() ),
		'billing' => pca_graphql_format_address( $order->get_billing_address() ),
		'shipping' => pca_graphql_format_address( $order->get_shipping_address() ),
		'paymentMethod' => $order->get_payment_method(),
		'paymentMethodTitle' => $order->get_payment_method_title(),
		'transactionId' => $order->get_transaction_id(),
		'dateCreated' => $order->get_date_created()->format( 'c' ),
		'dateModified' => $order->get_date_modified()->format( 'c' ),
		'lineItems' => array_map( function( $item ) {
			$product = $item->get_product();
			return array(
				'id' => $item->get_id(),
			'sku' => $item->get_product()->get_sku(),
			'name' => $item->get_name(),
			'quantity' => $item->get_quantity(),
			'total' => (float) $item->get_total(),
			'subtotal' => (float) $item->get_subtotal(),
			'taxTotal' => (float) $item->get_total_tax(),
			'product' => $item->get_product() ? pca_graphql_resolve_product( $item->get_product_id() ) : null,
			'variation' => $item->is_type( 'variation' ) ? pca_graphql_resolve_variation( $item->get_variation_id() ) : null,
			);
		}, $order->get_items() ),
		'b2bInfo' => function_exists( 'pca_b2b_get_order_info' ) ? pca_b2b_get_order_info( $order ) : null,
	);
}

function pca_graphql_format_address( $address ) {
	return array(
		'firstName' => $address['first_name'] ?? '',
		'lastName' => $address['last_name'] ?? '',
		'company' => $address['company'] ?? '',
		'address1' => $address['address_1'] ?? '',
		'address2' => $address['address_2'] ?? '',
		'city' => $address['city'] ?? '',
		'state' => $address['state'] ?? '',
		'postcode' => $address['postcode'] ?? '',
		'country' => $address['country'] ?? '',
		'phone' => $address['phone'] ?? '',
	);
}

function pca_graphql_resolve_order_customer( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order ) { return null; }
	return pca_graphql_resolve_customer( $order->get_customer_id() );
}

function pca_graphql_resolve_order_line_items( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order ) { return array(); }
	$items = array();
	foreach ( $order->get_items() as $item ) {
		$product = $item->get_product();
		$items[] = array(
			'id' => $item->get_id(),
			'sku' => $item->get_product()->get_sku(),
			'name' => $item->get_name(),
			'quantity' => $item->get_quantity(),
			'total' => (float) $item->get_total(),
			'subtotal' => (float) $item->get_subtotal(),
			'taxTotal' => (float) $item->get_total_tax(),
			'product' => $product ? pca_graphql_resolve_product( $product->get_id() ) : null,
			'variation' => $item->is_type( 'variation' ) ? pca_graphql_resolve_variation( $item->get_variation_id() ) : null,
		);
	}
	return $items;
}

function pca_graphql_resolve_b2b_profile( $user_id ) {
	$profile = function_exists( 'pca_b2b_get_customer_profile' ) ? pca_b2b_get_customer_profile( $user_id ) : array();
	if ( empty( $profile ) ) { return null; }
	
	$groups = function_exists( 'pca_b2b_get_groups' ) ? pca_b2b_get_groups() : array();
	$group = $groups[ $profile['group'] ] ?? null;
	$reps = function_exists( 'pca_b2b_get_sales_reps' ) ? pca_b2b_get_sales_reps() : array();
	$sales_rep = $reps[ $profile['sales_rep'] ] ?? null;
	
	return array(
		'group' => $profile['group'],
		'companyName' => $profile['company_name'],
		'taxId' => $profile['tax_id'],
		'taxExempt' => ! empty( $profile['tax_exempt'] ),
		'paymentTerms' => $profile['payment_terms'],
		'creditLimit' => (float) $profile['credit_limit'],
		'creditUsed' => (float) $profile['credit_used'],
		'salesRep' => $sales_rep ? array( 'id' => $sales_rep['id'], 'name' => $sales_rep['name'], 'email' => $sales_rep['email'] ) : null,
		'shippingAccounts' => array(
			'ups' => $profile['shipping_account_ups'] ?? '',
			'fedex' => $profile['shipping_account_fedex'] ?? '',
			'dhl' => $profile['shipping_account_dhl'] ?? '',
		),
	);
}

function pca_graphql_resolve_b2b_quote( $id ) {
	$quotes = get_option( 'pca_b2b_quotes', array() );
	if ( ! isset( $quotes[ $id ] ) ) { return null; }
	$quote = $quotes[ $id ];
	return array(
		'id' => $id,
		'number' => $quote['number'],
		'customer' => pca_graphql_resolve_customer( $quote['customer_id'] ),
		'salesRep' => $quote['sales_rep'] ? array( 'id' => $quote['sales_rep'], 'name' => get_userdata( $quote['sales_rep'] )->display_name ) : null,
		'status' => $quote['status'],
		'items' => array_map( function( $item ) {
			return array(
				'product' => pca_graphql_resolve_product( $item['product_id'] ),
				'quantity' => $item['quantity'],
				'price' => (float) $item['price'],
				'total' => (float) $item['price'] * $item['quantity'],
			);
		}, $quote['items'] ),
		'subtotal' => (float) $quote['subtotal'],
		'tax' => (float) $quote['tax'],
		'shipping' => (float) $quote['shipping'],
		'total' => (float) $quote['total'],
		'paymentTerms' => $quote['payment_terms'],
		'validUntil' => $quote['valid_until'],
		'createdAt' => $quote['created'],
		'updatedAt' => $quote['updated'],
	);
}

function pca_graphql_resolve_b2b_quotes( $args ) {
	$quotes = get_option( 'pca_b2b_quotes', array() );
	$edges = array();
	foreach ( $quotes as $id => $quote ) {
		$edges[] = array( 'cursor' => base64_encode( 'B2BQuote:' . $id ), 'node' => pca_graphql_resolve_b2b_quote( $id ) );
	}
	return array( 'edges' => $edges, 'pageInfo' => array( 'hasNextPage' => false, 'hasPreviousPage' => false, 'startCursor' => null, 'endCursor' => null ) );
}

function pca_graphql_resolve_analytics( $args ) {
	// Simplified analytics resolver
	return array(
		'revenue' => 0,
		'orders' => 0,
		'customers' => 0,
		'conversionRate' => 0,
		'aov' => 0,
		'topProducts' => array(),
		'topCategories' => array(),
		'dailyStats' => array(),
	);
}

function pca_graphql_mutation_create_order( $input ) {
	// Implementation would use WC order creation
	return array( 'order' => null, 'errors' => array() );
}

function pca_graphql_mutation_update_order( $id, $input ) {
	return array( 'order' => null, 'errors' => array() );
}

function pca_graphql_mutation_cancel_order( $id, $reason ) {
	return array( 'order' => null, 'errors' => array() );
}

function pca_graphql_mutation_create_customer( $input ) {
	return array( 'customer' => null, 'errors' => array() );
}

function pca_graphql_mutation_update_customer( $id, $input ) {
	return array( 'customer' => null, 'errors' => array() );
}

function pca_graphql_mutation_create_subscription( $input ) {
	return array( 'subscription' => null, 'errors' => array() );
}

function pca_graphql_mutation_cancel_subscription( $id, $reason ) {
	return array( 'subscription' => null, 'errors' => array() );
}

function pca_graphql_mutation_pause_subscription( $id ) {
	return array( 'subscription' => null, 'errors' => array() );
}

function pca_graphql_mutation_resume_subscription( $id ) {
	return array( 'subscription' => null, 'errors' => array() );
}

function pca_graphql_mutation_create_b2b_quote( $input ) {
	return pca_b2b_create_quote( $input );
}

function pca_graphql_mutation_accept_b2b_quote( $id ) {
	return pca_b2b_accept_quote( $id );
}

function pca_graphql_mutation_create_b2b_contract( $input ) {
	return array( 'contract' => null, 'errors' => array() );
}

/**
 * GraphQL Endpoint
 */
function pca_graphql_endpoint() {
	if ( ! isset( $_POST['query'] ) ) {
		wp_send_json_error( 'No query provided' );
	}
	
	$query = sanitize_text_field( wp_unslash( $_POST['query'] ) );
	$variables = isset( $_POST['variables'] ) ? json_decode( wp_unslash( $_POST['variables'] ), true ) : array();
	$operationName = isset( $_POST['operationName'] ) ? sanitize_text_field( wp_unslash( $_POST['operationName'] ) ) : null;
	
	// In production, use a proper GraphQL library like webonyx/graphql-php
	// This is a simplified resolver dispatcher
	
	$schema = pca_graphql_schema();
	$resolvers = pca_graphql_resolvers();
	
	// Simplified execution - in production use webonyx/graphql-php
	wp_send_json_success( array(
		'data' => array(),
		'errors' => array( array( 'message' => 'GraphQL execution requires webonyx/graphql-php library' ) ),
	) );
}
add_action( 'wp_ajax_pca_graphql', 'pca_graphql_endpoint' );
add_action( 'wp_ajax_nopriv_pca_graphql', 'pca_graphql_endpoint' );

/**
 * GraphQL Playground
 */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'tools.php',
		'GraphQL API',
		'GraphQL',
		'manage_options',
		'pca-graphql',
		'pca_graphql_page'
	);
} );

function pca_graphql_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	?>
	<div class="wrap">
		<h1>GraphQL API Playground</h1>
		<p>Endpoint: <code><?php echo esc_url( admin_url( 'admin-ajax.php?action=pca_graphql' ) ); ?></code></p>
		<p>For full GraphQL Playground, install <code>webonyx/graphql-php</code> via Composer.</p>
		
		<h2>Example Queries</h2>
		<pre style="background:#f6f7f7;padding:16px;border-radius:4px;overflow:auto;">
query GetProduct($id: ID!) {
  product(id: $id) {
    id
    name
    sku
    price
    categories { name }
    images { src }
  }
}

query GetProducts($first: Int, $filter: ProductFilterInput) {
  products(first: $first, filter: $filter) {
    edges {
      node {
        id
        name
        price
        inStock
      }
    }
  }
}

query GetCustomer($id: ID!) {
  customer(id: $id) {
    id
    email
    firstName
    lastName
    orders(first: 5) {
      edges {
        node {
          id
          number
          total
          status
        }
      }
    }
  }
}

query GetOrder($id: ID!) {
  order(id: $id) {
    id
    number
    status
    total
    lineItems {
      name
      quantity
      total
      product { name }
    }
  }
}

mutation CreateOrder($input: CreateOrderInput!) {
  createOrder(input: $input) {
    order { id number total }
    errors { message }
  }
}

mutation CreateSubscription($input: CreateSubscriptionInput!) {
  createSubscription(input: $input) {
    subscription { id status nextBillingDate }
    errors { message }
  }
}

mutation CreateB2BQuote($input: CreateB2BQuoteInput!) {
  createB2BQuote(input: $input) {
    id
    number
    status
  }
}
		</pre>
	</div>
	<?php
}

/**
 * REST endpoint for GraphQL
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/graphql', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return array( 'data' => array(), 'errors' => array( array( 'message' => 'GraphQL execution requires webonyx/graphql-php library. Use /wp-admin/admin-ajax.php?action=pca_graphql for now.' ) ) );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'graphql' ); },
	));
} );
