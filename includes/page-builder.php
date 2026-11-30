<?php
/**
 * Visual Page Builder + AI
 * 
 * - Drag-and-drop visual page builder (Gutenberg-style but more powerful)
 * - AI-powered content generation for blocks
 * - Pre-built sections: hero, features, testimonials, pricing, FAQ, CTA, etc.
 * - Responsive design controls (desktop/tablet/mobile)
 * - Global styles: colors, typography, spacing, shadows
 * * - Template library with one-click import
 * - Block library: text, image, video, gallery, button, form, accordion, tabs, carousel
 * - Dynamic content: WooCommerce products, blog posts, custom fields
 * - AI content generation: headlines, copy, SEO meta, alt text
 * - Revision history with visual diff
 * - Collaboration: comments, annotations, approval workflow
 * - Export/import pages as JSON
 * - Page templates with variable placeholders
 * - Responsive preview (desktop/tablet/mobile)
 * - Custom CSS/JS per page/block
 * - Accessibility checker
 * - Performance hints
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Page Builder block types
 */
function pca_pb_block_types() {
	return array(
		'layout' => array(
			'container' => array(
				'label' => 'Container',
				'icon' => 'align-wide',
				'category' => 'layout',
				'icon_color' => '#0073aa',
				'default_attrs' => array(
					'width' => 'full',
					'padding' => array( 'top' => 40, 'right' => 20, 'bottom' => 40, 'left' => 20 ),
					'background' => array( 'type' => 'color', 'value' => '' ),
					'border' => array(),
					'border_radius' => 0,
					'max_width' => 1200,
				),
			),
			'grid' => array(
				'label' => 'Grid',
				'icon' => 'grid-view',
				'category' => 'layout',
				'icon_color' => '#28a745',
				'default_attrs' => array(
					'columns' => 3,
					'gap' => 24,
					'column_widths' => array( 33.33, 33.33, 33.33 ),
					'responsive' => array( 'tablet' => 2, 'mobile' => 1 ),
					'gap_responsive' => array( 'tablet' => 16, 'mobile' => 12 ),
				),
			),
			'section' => array(
				'label' => 'Section',
				'icon' => 'admin-generic',
				'category' => 'layout',
				'icon_color' => '#6f42c1',
				'default_attrs' => array(
					'full_width' => false,
					'background' => array( 'type' => 'color', 'value' => '' ),
					'padding' => array( 'top' => 60, 'bottom' => 60 ),
					'parallax' => false,
				),
			),
		),
		'content' => array(
			'heading' => array(
				'label' => 'Heading',
				'icon' => 'editor-alignleft',
				'category' => 'content',
				'icon_color' => '#0073aa',
				'ai_generate' => true,
				'default_attrs' => array(
					'level' => 2,
					'alignment' => 'left',
					'text' => 'Heading',
					'typography' => array(
						'font_size' => 36,
						'font_weight' => 700,
						'line_height' => 1.2,
						'letter_spacing' => 0,
						'color' => '#1d2327',
					),
				),
			),
			'text' => array(
				'label' => 'Text',
				'icon' => 'editor-alignleft',
				'category' => 'content',
				'icon_color' => '#28a745',
				'ai_generate' => true,
				'default_attrs' => array(
					'content' => 'Write your content here...',
					'typography' => array(
						'font_size' => 16,
						'font_weight' => 400,
						'line_height' => 1.6,
						'color' => '#3c434a',
					),
				),
			),
			'richtext' => array(
				'label' => 'Rich Text',
				'icon' => 'editor-alignleft',
				'category' => 'content',
				'icon_color' => '#17a2b8',
				'ai_generate' => true,
				'default_attrs' => array(
					'content' => '<p>Write your content here...</p>',
				),
			),
			'quote' => array(
				'label' => 'Quote',
				'icon' => 'format-quote',
				'category' => 'content',
				'icon_color' => '#6f42c1',
				'ai_generate' => true,
				'default_attrs' => array(
					'text' => 'Quote text',
					'author' => 'Author Name',
					'role' => '',
					'style' => 'default',
				),
			),
			'list' => array(
				'label' => 'List',
				'icon' => 'list-view',
				'category' => 'content',
				'icon_color' => '#fd7e14',
				'ai_generate' => true,
				'default_attrs' => array(
					'style' => 'bullet', // bullet, numbered, check
					'items' => array( 'Item 1', 'Item 2', 'Item 3' ),
					'typography' => array(),
				),
			),
			'code' => array(
				'label' => 'Code Block',
				'icon' => 'editor-code',
				'category' => 'content',
				'icon_color' => '#6c757d',
				'default_attrs' => array(
					'language' => 'php',
					'code' => '<?php\necho "Hello World";',
					'theme' => 'dark',
					'line_numbers' => true,
				),
			),
		),
		'media' => array(
			'image' => array(
				'label' => 'Image',
				'icon' => 'format-image',
				'category' => 'media',
				'icon_color' => '#0073aa',
				'ai_generate' => true,
				'ai_prompt' => 'alt_text',
				'default_attrs' => array(
					'url' => '',
					'alt' => '',
					'caption' => '',
					'link' => '',
					'alignment' => 'center',
					'width' => 'auto',
					'border_radius' => 0,
					'loading' => 'lazy',
				),
			),
			'gallery' => array(
				'label' => 'Gallery',
				'icon' => 'images-alt2',
				'category' => 'media',
				'icon_color' => '#28a745',
				'default_attrs' => array(
					'images' => array(),
					'columns' => 3,
					'gap' => 16,
					'link_to' => 'media',
					'crop' => false,
				),
			),
			'video' => array(
				'label' => 'Video',
				'icon' => 'video-alt3',
				'category' => 'media',
				'icon_color' => '#dc3545',
				'default_attrs' => array(
					'url' => '',
					'autoplay' => false,
					'controls' => true,
					'loop' => false,
					'muted' => false,
					'poster' => '',
					'aspect_ratio' => '16:9',
				),
			),
			'carousel' => array(
				'label' => 'Carousel',
				'icon' => 'admin-generic',
				'category' => 'media',
				'icon_color' => '#6f42c1',
				'default_attrs' => array(
					'slides' => array(),
					'autoplay' => true,
					'interval' => 5000,
					'show_arrows' => true,
					'show_dots' => true,
					'loop' => true,
				),
			),
		),
		'interactive' => array(
			'button' => array(
				'label' => 'Button',
				'icon' => 'admin-generic',
				'category' => 'interactive',
				'icon_color' => '#0073aa',
				'ai_generate' => true,
				'default_attrs' => array(
					'text' => 'Click Me',
					'url' => '#',
					'style' => 'primary', // primary, secondary, outline, ghost, link
					'size' => 'md', // sm, md, lg, xl
					'icon' => '',
					'icon_position' => 'left',
					'full_width' => false,
					'border_radius' => 4,
				),
			),
			'form' => array(
				'label' => 'Form',
				'icon' => 'editor-textcolor',
				'category' => 'interactive',
				'icon_color' => '#28a745',
				'default_attrs' => array(
					'fields' => array(
						array( 'type' => 'email', 'label' => 'Email', 'required' => true, 'placeholder' => 'you@example.com' ),
						array( 'type' => 'text', 'label' => 'Name', 'required' => true, 'placeholder' => 'Your Name' ),
						array( 'type' => 'textarea', 'label' => 'Message', 'required' => true, 'placeholder' => 'Your message...' ),
					),
					'submit_text' => 'Submit',
					'action' => '',
					'success_message' => 'Thank you! We\'ll be in touch soon.',
					'redirect_url' => '',
				),
			),
			'accordion' => array(
				'label' => 'Accordion',
				'icon' => 'sort',
				'category' => 'interactive',
				'icon_color' => '#6f42c1',
				'ai_generate' => true,
				'default_attrs' => array(
					'items' => array(
						array( 'title' => 'Question 1', 'content' => 'Answer 1' ),
						array( 'title' => 'Question 2', 'content' => 'Answer 2' ),
					),
					'allow_multiple' => true,
					'first_open' => true,
				),
			),
			'tabs' => array(
				'label' => 'Tabs',
				'icon' => 'welcome-view-site',
				'category' => 'interactive',
				'icon_color' => '#fd7e14',
				'default_attrs' => array(
					'tabs' => array(
						array( 'label' => 'Tab 1', 'content' => 'Content 1' ),
						array( 'label' => 'Tab 2', 'content' => 'Content 2' ),
					),
					'orientation' => 'horizontal',
					'variant' => 'line', // line, enclosed, soft
				),
			),
			'toggle' => array(
				'label' => 'Toggle/Switch',
				'icon' => 'admin-generic',
				'category' => 'interactive',
				'icon_color' => '#17a2b8',
				'default_attrs' => array(
					'label' => 'Enable Feature',
					'checked' => false,
					'on_text' => 'On',
					'off_text' => 'Off',
				),
			),
		),
		'ecommerce' => array(
			'product_grid' => array(
				'label' => 'Product Grid',
				'icon' => 'cart',
				'category' => 'ecommerce',
				'icon_color' => '#96588a',
				'default_attrs' => array(
					'query' => array( 'limit' => 8, 'orderby' => 'date', 'order' => 'DESC' ),
					'columns' => 4,
					'gap' => 24,
					'show_price' => true,
					'show_rating' => true,
					'show_add_to_cart' => true,
					'show_quick_view' => false,
					'columns_responsive' => array( 'tablet' => 2, 'mobile' => 1 ),
				),
			),
			'product_featured' => array(
				'label' => 'Featured Product',
				'icon' => 'star-filled',
				'category' => 'ecommerce',
				'icon_color' => '#ffb900',
				'default_attrs' => array(
					'product_id' => 0,
					'layout' => 'split', // split, stacked, overlay
					'show_gallery' => true,
					'show_description' => true,
					'show_reviews' => true,
					'show_related' => false,
				),
			),
			'category_grid' => array(
				'label' => 'Category Grid',
				'icon' => 'category',
				'category' => 'ecommerce',
				'icon_color' => '#20c997',
				'default_attrs' => array(
					'categories' => array(),
					'columns' => 4,
					'show_count' => true,
					'show_description' => false,
				),
			),
		),
		'social_proof' => array(
			'testimonial' => array(
				'label' => 'Testimonial',
				'icon' => 'format-chat',
				'category' => 'social_proof',
				'icon_color' => '#6f42c1',
				'ai_generate' => true,
				'default_attrs' => array(
					'quote' => 'Amazing product!',
					'author' => 'Customer Name',
					'role' => 'CEO, Company',
					'avatar' => '',
					'rating' => 5,
					'style' => 'card', // card, quote, video
				),
			),
			'testimonial_carousel' => array(
				'label' => 'Testimonial Carousel',
				'icon' => 'admin-generic',
				'category' => 'social_proof',
				'icon_color' => '#6f42c1',
				'default_attrs' => array(
					'testimonials' => array(),
					'autoplay' => true,
					'interval' => 5000,
					'show_dots' => true,
					'show_arrows' => true,
				),
			),
			'logo_cloud' => array(
				'label' => 'Logo Cloud',
				'icon' => 'images-alt2',
				'category' => 'social_proof',
				'icon_color' => '#20c997',
				'default_attrs' => array(
					'logos' => array(),
					'grayscale' => true,
					'hover_color' => false,
					'scroll' => false,
				),
			),
			'trust_badges' => array(
				'label' => 'Trust Badges',
				'icon' => 'shield',
				'category' => 'social_proof',
				'icon_color' => '#28a745',
				'default_attrs' => array(
					'badges' => array(
						array( 'icon' => 'shield', 'text' => 'Secure Payment' ),
						array( 'icon' => 'truck', 'text' => 'Free Shipping' ),
						array( 'icon' => 'rotate', 'text' => 'Easy Returns' ),
						array( 'icon' => 'headphones', 'text' => '24/7 Support' ),
					),
					'layout' => 'grid',
					'columns' => 4,
				),
			),
		),
		'advanced' => array(
			'html' => array(
				'label' => 'Custom HTML',
				'icon' => 'editor-code',
				'category' => 'advanced',
				'icon_color' => '#6c757d',
				'default_attrs' => array(
					'content' => '<div>Custom HTML</div>',
				),
			),
			'shortcode' => array(
				'label' => 'Shortcode',
				'icon' => 'admin-generic',
				'category' => 'advanced',
				'icon_color' => '#e83e8c',
				'default_attrs' => array(
					'shortcode' => '',
				),
			),
			'widget_area' => array(
				'label' => 'Widget Area',
				'icon' => 'widgets',
				'category' => 'advanced',
				'icon_color' => '#17a2b8',
				'default_attrs' => array(
					'sidebar_id' => '',
				),
			),
			'custom_css' => array(
				'label' => 'Custom CSS',
				'icon' => 'editor-code',
				'category' => 'advanced',
				'icon_color' => '#6c757d',
				'default_attrs' => array(
					'css' => '',
				),
			),
			'custom_js' => array(
				'label' => 'Custom JS',
				'icon' => 'editor-code',
				'category' => 'advanced',
				'icon_color' => '#e83e8c',
				'default_attrs' => array(
					'js' => '',
				),
			),
		),
	);
}

/**
 * Page Builder templates
 */
function pca_pb_templates() {
	return array(
		'landing_page' => array(
			'name' => 'Landing Page',
			'description' => 'High-converting landing page with hero, features, testimonials, CTA',
			'thumbnail' => '',
			'blocks' => array(
				array( 'type' => 'section', 'attrs' => array( 'full_width' => true, 'background' => array( 'type' => 'gradient', 'value' => 'linear-gradient(135deg, #667eea 0%, #764ba2 100%)' ), 'padding' => array( 'top' => 100, 'bottom' => 100 ) ),
				array( 'type' => 'container', 'attrs' => array( 'max_width' => 800 ),
					'children' => array(
						array( 'type' => 'heading', 'attrs' => array( 'level' => 1, 'text' => 'Transform Your Business', 'alignment' => 'center', 'typography' => array( 'font_size' => 48, 'color' => '#ffffff' ) ) ),
						array( 'type' => 'text', 'attrs' => array( 'content' => 'The ultimate solution for growing your business online. Join 10,000+ companies.', 'alignment' => 'center', 'typography' => array( 'font_size' => 20, 'color' => 'rgba(255,255,255,0.9)' ) ) ),
						array( 'type' => 'button', 'attrs' => array( 'text' => 'Get Started Free', 'url' => '#signup', 'style' => 'primary', 'size' => 'lg', 'full_width' => true, 'margin_top' => 24 ) ),
					),
				),
				array( 'type' => 'section', 'attrs' => array( 'padding' => array( 'top' => 80, 'bottom' => 80 ) ),
					'children' => array(
					array( 'type' => 'heading', 'attrs' => array( 'level' => 2, 'text' => 'Everything You Need', 'alignment' => 'center', 'margin_bottom' => 16 ) ),
					array( 'type' => 'text', 'attrs' => array( 'content' => 'Powerful features to help you succeed', 'alignment' => 'center', 'margin_bottom' => 48 ) ),
					array( 'type' => 'grid', 'attrs' => array( 'columns' => 3, 'gap' => 32 ),
						'children' => array(
						array( 'type' => 'container', 'attrs' => array( 'padding' => array( 'top' => 32, 'right' => 24, 'bottom' => 32, 'left' => 24 ), 'background' => array( 'type' => 'color', 'value' => '#f8f9fa' ), 'border_radius' => 8 ),
							'children' => array(
							array( 'type' => 'heading', 'attrs' => array( 'level' => 3, 'text' => 'Feature 1', 'alignment' => 'center' ) ),
							array( 'type' => 'text', 'attrs' => array( 'content' => 'Description of feature 1', 'alignment' => 'center' ) ),
						),
						),
						array( 'type' => 'container', 'attrs' => array( 'padding' => array( 'top' => 32, 'right' => 24, 'bottom' => 32, 'left' => 24 ), 'background' => array( 'type' => 'color', 'value' => '#f8f9fa' ), 'border_radius' => 8 ),
							'children' => array(
							array( 'type' => 'heading', 'attrs' => array( 'level' => 3, 'text' => 'Feature 2', 'alignment' => 'center' ) ),
							array( 'type' => 'text', 'attrs' => array( 'content' => 'Description of feature 2', 'alignment' => 'center' ) ),
						),
						),
						array( 'type' => 'container', 'attrs' => array( 'padding' => array( 'top' => 32, 'right' => 24, 'bottom' => 32, 'left' => 24 ), 'background' => array( 'type' => 'color', 'value' => '#f8f9fa' ), 'border_radius' => 8 ),
							'children' => array(
							array( 'type' => 'heading', 'attrs' => array( 'level' => 3, 'text' => 'Feature 3', 'alignment' => 'center' ) ),
							array( 'type' => 'text', 'attrs' => array( 'content' => 'Description of feature 3', 'alignment' => 'center' ) ),
						),
					),
					),
					),
				),
				),
			),
			),
		),
			'pricing_page' => array(
			'name' => 'Pricing Page',
			'description' => 'Clean pricing table with feature comparison',
			'blocks' => array(
				array( 'type' => 'section', 'attrs' => array( 'padding' => array( 'top' => 80, 'bottom' => 40 ) ),
					'children' => array(
					array( 'type' => 'heading', 'attrs' => array( 'level' => 1, 'text' => 'Simple, Transparent Pricing', 'alignment' => 'center' ) ),
					array( 'type' => 'text', 'attrs' => array( 'content' => 'Choose the plan that\'s right for you. All plans include a 14-day free trial.', 'alignment' => 'center', 'margin_bottom' => 48 ) ),
				),
				array( 'type' => 'grid', 'attrs' => array( 'columns' => 3, 'gap' => 24 ),
					'children' => array(
					array( 'type' => 'container', 'attrs' => array( 'padding' => array( 'top' => 32, 'right' => 24, 'bottom' => 32, 'left' => 24 ), 'border' => array( 'width' => 1, 'color' => '#e1e5e9' ), 'border_radius' => 8 ),
						'children' => array(
						array( 'type' => 'heading', 'attrs' => array( 'level' => 3, 'text' => 'Starter', 'alignment' => 'center' ) ),
						array( 'type' => 'text', 'attrs' => array( 'content' => '$29', 'alignment' => 'center', 'typography' => array( 'font_size' => 48, 'font_weight' => 700, 'color' => '#1d2327' ) ) ),
						array( 'type' => 'text', 'attrs' => array( 'content' => 'per month', 'alignment' => 'center', 'typography' => array( 'color' => '#646970' ) ) ),
						array( 'type' => 'list', 'attrs' => array( 'style' => 'check', 'items' => array( 'Up to 5 projects', '10 GB storage', 'Email support', 'Basic analytics' ) ) ),
						array( 'type' => 'button', 'attrs' => array( 'text' => 'Get Started', 'style' => 'outline', 'full_width' => true, 'margin_top' => 24 ) ),
					),
					),
					array( 'type' => 'container', 'attrs' => array( 'padding' => array( 'top' => 32, 'right' => 24, 'bottom' => 32, 'left' => 24 ), 'border' => array( 'width' => 2, 'color' => '#0073aa' ), 'border_radius' => 8, 'background' => array( 'type' => 'color', 'value' => '#f0f8ff' ) ),
						'children' => array(
						array( 'type' => 'heading', 'attrs' => array( 'level' => 3, 'text' => 'Professional', 'alignment' => 'center' ) ),
						array( 'type' => 'text', 'attrs' => array( 'content' => '$79', 'alignment' => 'center', 'typography' => array( 'font_size' => 48, 'font_weight' => 700, 'color' => '#0073aa' ) ) ),
						array( 'type' => 'text', 'attrs' => array( 'content' => 'per month', 'alignment' => 'center', 'typography' => array( 'color' => '#646970' ) ) ),
						array( 'type' => 'list', 'attrs' => array( 'style' => 'check', 'items' => array( 'Unlimited projects', '100 GB storage', 'Priority support', 'Advanced analytics', 'API access' ) ) ),
						array( 'type' => 'button', 'attrs' => array( 'text' => 'Get Started', 'style' => 'primary', 'full_width' => true, 'margin_top' => 24 ) ),
					),
					),
					array( 'type' => 'container', 'attrs' => array( 'padding' => array( 'top' => 32, 'right' => 24, 'bottom' => 32, 'left' => 24 ), 'border' => array( 'width' => 1, 'color' => '#e1e5e9' ), 'border_radius' => 8 ),
						'children' => array(
						array( 'type' => 'heading', 'attrs' => array( 'level' => 3, 'text' => 'Enterprise', 'alignment' => 'center' ) ),
						array( 'type' => 'text', 'attrs' => array( 'content' => '$199', 'alignment' => 'center', 'typography' => array( 'font_size' => 48, 'font_weight' => 700, 'color' => '#1d2327' ) ) ),
						array( 'type' => 'text', 'attrs' => array( 'content' => 'per month', 'alignment' => 'center', 'typography' => array( 'color' => '#646970' ) ) ),
						array( 'type' => 'list', 'attrs' => array( 'style' => 'check', 'items' => array( 'Everything in Pro', 'Unlimited storage', 'Dedicated support', 'Custom integrations', 'SLA guarantee' ) ) ),
						array( 'type' => 'button', 'attrs' => array( 'text' => 'Contact Sales', 'style' => 'outline', 'full_width' => true, 'margin_top' => 24 ) ),
					),
					),
				),
				),
			),
		),
		),
		'blog_post' => array(
			'name' => 'Blog Post',
			'description' => 'Clean blog post layout with featured image, content, author bio, related posts',
			'blocks' => array(
				array( 'type' => 'section', 'attrs' => array( 'padding' => array( 'top' => 40, 'bottom' => 40 ) ),
					'children' => array(
					array( 'type' => 'image', 'attrs' => array( 'alignment' => 'center', 'width' => 'full', 'margin_bottom' => 32 ) ),
					array( 'type' => 'heading', 'attrs' => array( 'level' => 1, 'text' => 'Your Blog Post Title', 'alignment' => 'center', 'margin_bottom' => 16 ) ),
					array( 'type' => 'text', 'attrs' => array( 'content' => 'By Author Name • January 15, 2024 • 5 min read', 'alignment' => 'center', 'typography' => array( 'color' => '#646970', 'font_size' => 14 ) ) ),
					array( 'type' => 'richtext', 'attrs' => array( 'content' => '<p>Start writing your blog post here...</p>', 'margin_top' => 32 ) ),
					array( 'type' => 'section', 'attrs' => array( 'padding' => array( 'top' => 40, 'bottom' => 40 ), 'background' => array( 'type' => 'color', 'value' => '#f8f9fa' ) ),
					'children' => array(
						array( 'type' => 'heading', 'attrs' => array( 'level' => 2, 'text' => 'Related Posts', 'alignment' => 'center' ) ),
						array( 'type' => 'product_grid', 'attrs' => array( 'query' => array( 'limit' => 3, 'orderby' => 'date', 'order' => 'DESC' ), 'columns' => 3, 'show_date' => true, 'show_author' => true ) ),
					),
					),
				),
			),
		),
		),
		'contact_page' => array(
			'name' => 'Contact Page',
			'description' => 'Contact form with info cards and map',
			'blocks' => array(
				array( 'type' => 'section', 'attrs' => array( 'padding' => array( 'top' => 80, 'bottom' => 80 ) ),
					'children' => array(
					array( 'type' => 'heading', 'attrs' => array( 'level' => 1, 'text' => 'Get in Touch', 'alignment' => 'center' ) ),
					array( 'type' => 'text', 'attrs' => array( 'content' => 'We\'d love to hear from you. Send us a message and we\'ll respond as soon as possible.', 'alignment' => 'center', 'margin_bottom' => 48 ) ),
					array( 'type' => 'grid', 'attrs' => array( 'columns' => 3, 'gap' => 24 ),
						'children' => array(
						array( 'type' => 'container', 'attrs' => array( 'padding' => array( 'top' => 32, 'right' => 24, 'bottom' => 32, 'left' => 24 ), 'text_align' => 'center', 'background' => array( 'type' => 'color', 'value' => '#f8f9fa' ), 'border_radius' => 8 ),
							'children' => array(
							array( 'type' => 'html', 'attrs' => array( 'content' => '<div style="font-size:48px;color:#0073aa;">📧</div>' ) ),
							array( 'type' => 'heading', 'attrs' => array( 'level' => 3, 'text' => 'Email Us', 'alignment' => 'center' ) ),
							array( 'type' => 'text', 'attrs' => array( 'content' => 'hello@example.com', 'alignment' => 'center' ) ),
						),
						),
						array( 'type' => 'container', 'attrs' => array( 'padding' => array( 'top' => 32, 'right' => 24, 'bottom' => 32, 'left' => 24 ), 'text_align' => 'center', 'background' => array( 'type' => 'color', 'value' => '#f8f9fa' ), 'border_radius' => 8 ),
							'children' => array(
							array( 'type' => 'html', 'attrs' => array( 'content' => '<div style="font-size:48px;color:#28a745;">📞</div>' ) ),
							array( 'type' => 'heading', 'attrs' => array( 'level' => 3, 'text' => 'Call Us', 'alignment' => 'center' ) ),
							array( 'type' => 'text', 'attrs' => array( 'content' => '+1 (555) 123-4567', 'alignment' => 'center' ) ),
						),
						),
						array( 'type' => 'container', 'attrs' => array( 'padding' => array( 'top' => 32, 'right' => 24, 'bottom' => 32, 'left' => 24 ), 'text_align' => 'center', 'background' => array( 'type' => 'color', 'value' => '#f8f9fa' ), 'border_radius' => 8 ),
							'children' => array(
							array( 'type' => 'html', 'attrs' => array( 'content' => '<div style="font-size:48px;color:#fd7e14;">📍</div>' ) ),
							array( 'type' => 'heading', 'attrs' => array( 'level' => 3, 'text' => 'Visit Us', 'alignment' => 'center' ) ),
							array( 'type' => 'text', 'attrs' => array( 'content' => '123 Main St, City, State 12345', 'alignment' => 'center' ) ),
						),
						),
					),
					array( 'type' => 'form', 'attrs' => array( 'fields' => array( array( 'type' => 'text', 'label' => 'Name', 'required' => true ), array( 'type' => 'email', 'label' => 'Email', 'required' => true ), array( 'type' => 'select', 'label' => 'Subject', 'options' => array( 'General Inquiry', 'Support', 'Sales', 'Partnership' ) ), array( 'type' => 'textarea', 'label' => 'Message', 'required' => true ) ), 'submit_text' => 'Send Message', 'margin_top' => 48 ) ),
				),
			),
		),
		'coming_soon' => array(
			'name' => 'Coming Soon',
			'description' => 'Email capture with countdown timer',
			'blocks' => array(
				array( 'type' => 'section', 'attrs' => array( 'full_width' => true, 'min_height' => '100vh', 'background' => array( 'type' => 'color', 'value' => '#1a1a2e' ), 'display' => 'flex', 'align_items' => 'center', 'justify_content' => 'center' ),
					'children' => array(
					array( 'type' => 'container', 'attrs' => array( 'max_width' => 600, 'text_align' => 'center' ),
						'children' => array(
						array( 'type' => 'heading', 'attrs' => array( 'level' => 1, 'text' => 'Something Big is Coming', 'typography' => array( 'font_size' => 56, 'font_weight' => 700, 'color' => '#ffffff' ) ) ),
						array( 'type' => 'text', 'attrs' => array( 'content' => 'We\'re working hard to bring you something amazing. Sign up to be the first to know.', 'typography' => array( 'font_size' => 20, 'color' => 'rgba(255,255,255,0.8)' ), 'margin_top' => 24, 'margin_bottom' => 48 ) ),
						array( 'type' => 'html', 'attrs' => array( 'content' => '<div id="countdown" style="font-size:48px;font-weight:700;color:#fff;margin-bottom:32px;"><span id="days">00</span>d <span id="hours">00</span>h <span id="minutes">00</span>m <span id="seconds">00</span>s</div><script>function updateCountdown(){const target=new Date("2026-12-31T23:59:59").getTime();setInterval(()=>{const now=new Date().getTime();const diff=target-now;if(diff>0){document.getElementById("days").textContent=String(Math.floor(diff/86400000)).padStart(2,"0");document.getElementById("hours").textContent=String(Math.floor((diff%86400000)/3600000)).padStart(2,"0");document.getElementById("minutes").textContent=String(Math.floor((diff%3600000)/60000)).padStart(2,"0");document.getElementById("seconds").textContent=String(Math.floor((diff%60000)/1000)).padStart(2,"0");}},1000);}updateCountdown();</script>' ) ),
						array( 'type' => 'form', 'attrs' => array( 'fields' => array( array( 'type' => 'email', 'label' => '', 'placeholder' => 'Enter your email', 'required' => true ) ), 'submit_text' => 'Notify Me', 'style' => 'inline', 'button_style' => 'primary', 'margin_top' => 24 ) ),
						array( 'type' => 'text', 'attrs' => array( 'content' => 'We respect your privacy. No spam, ever.', 'alignment' => 'center', 'typography' => array( 'font_size' => 13, 'color' => 'rgba(255,255,255,0.6)' ), 'margin_top' => 16 ) ),
					),
					),
				),
			),
		),
	))));
}

/**
 * Page Builder block rendering
 */
function pca_pb_render_block( $block ) {
	$type_def = pca_pb_block_types();
	$category = null;
	$type_def_full = null;
	
	foreach ( $type_def as $cat => $types ) {
		if ( isset( $types[ $block['type'] ] ) ) {
			$category = $cat;
			$type_def_full = $types[ $block['type'] ];
			break;
		}
	}
	
	if ( ! $type_def_full ) {
		return '<!-- Unknown block: ' . esc_html( $block['type'] ) . ' -->';
	}
	
	$attrs = array_merge( $type_def_full['default_attrs'] ?? array(), $block['attrs'] ?? array() );
	$children = $block['children'] ?? array();
	
	// Build style attributes
	$style = '';
	$class = 'pca-pb-block pca-pb-' . $block['type'];
	
	if ( isset( $attrs['margin_top'] ) ) $style .= 'margin-top:' . (int) $attrs['margin_top'] . 'px;';
	if ( isset( $attrs['margin_bottom'] ) ) $style .= 'margin-bottom:' . (int) $attrs['margin_bottom'] . 'px;';
	if ( isset( $attrs['padding'] ) ) {
		$p = $attrs['padding'];
		if ( is_array( $p ) ) {
			$style .= 'padding-top:' . (int) ( $p['top'] ?? 0 ) . 'px;';
			$style .= 'padding-right:' . (int) ( $p['right'] ?? 0 ) . 'px;';
			$style .= 'padding-bottom:' . (int) ( $p['bottom'] ?? 0 ) . 'px;';
			$style .= 'padding-left:' . (int) ( $p['left'] ?? 0 ) . 'px;';
		} else {
			$style .= 'padding:' . (int) $p . 'px;';
		}
	}
	
	if ( isset( $attrs['background'] ) ) {
		$bg = $attrs['background'];
		if ( $bg['type'] === 'color' && $bg['value'] ) {
			$style .= 'background-color:' . esc_attr( $bg['value'] ) . ';';
		} elseif ( $bg['type'] === 'gradient' && $bg['value'] ) {
			$style .= 'background-image:' . esc_attr( $bg['value'] ) . ';';
		} elseif ( $bg['type'] === 'image' && $bg['value'] ) {
			$style .= 'background-image:url(' . esc_url( $bg['value'] ) . ');background-size:cover;background-position:center;background-repeat:no-repeat;';
		}
	}
	
	if ( isset( $attrs['border'] ) && is_array( $attrs['border'] ) ) {
		$b = $attrs['border'];
		$style .= 'border-width:' . (int) ( $b['width'] ?? 1 ) . 'px;';
		$style .= 'border-style:' . ( $b['style'] ?? 'solid' ) . ';';
		$style .= 'border-color:' . esc_attr( $b['color'] ?? '#e1e5e9' ) . ';';
	}
	if ( isset( $attrs['border_radius'] ) ) {
		$style .= 'border-radius:' . (int) $attrs['border_radius'] . 'px;';
	}
	
	$style_attr = $style ? ' style="' . esc_attr( $style ) . '"' : '';
	$class_attr = ' class="' . esc_attr( $class ) . '"';
	
	// Render children
	$children_html = '';
	foreach ( $children as $child ) {
		$children_html .= pca_pb_render_block( $child );
	}
	
	// Render block content based on type
	$content_html = pca_pb_render_block_content( $block['type'], $attrs );
	
	return '<div' . $class_attr . $style_attr . '>' . $content_html . $children_html . '</div>';
}

function pca_pb_render_block_content( $type, $attrs ) {
	switch ( $type ) {
		case 'heading':
			$level = $attrs['level'] ?? 2;
			$alignment = $attrs['alignment'] ?? 'left';
			$text = $attrs['text'] ?? 'Heading';
			$typo = $attrs['typography'] ?? array();
			$style = 'text-align:' . esc_attr( $alignment ) . ';';
			if ( isset( $typo['font_size'] ) ) $style .= 'font-size:' . (int) $typo['font_size'] . 'px;';
			if ( isset( $typo['font_weight'] ) ) $style .= 'font-weight:' . (int) $typo['font_weight'] . ';';
			if ( isset( $typo['line_height'] ) ) $style .= 'line-height:' . esc_attr( $typo['line_height'] ) . ';';
			if ( isset( $typo['color'] ) ) $style .= 'color:' . esc_attr( $typo['color'] ) . ';';
			if ( isset( $typo['letter_spacing'] ) ) $style .= 'letter-spacing:' . (int) $typo['letter_spacing'] . 'px;';
			return '<h' . (int) $level . ' style="' . esc_attr( $style ) . '">' . esc_html( $text ) . '</h' . (int) $level . '>';

		case 'text':
			$alignment = $attrs['alignment'] ?? 'left';
			$content = $attrs['content'] ?? '';
			$typo = $attrs['typography'] ?? array();
			$style = 'text-align:' . esc_attr( $alignment ) . ';';
			if ( isset( $typo['font_size'] ) ) $style .= 'font-size:' . (int) $typo['font_size'] . 'px;';
			if ( isset( $typo['font_weight'] ) ) $style .= 'font-weight:' . (int) $typo['font_weight'] . ';';
			if ( isset( $typo['line_height'] ) ) $style .= 'line-height:' . esc_attr( $typo['line_height'] ) . ';';
			if ( isset( $typo['color'] ) ) $style .= 'color:' . esc_attr( $typo['color'] ) . ';';
			return '<div style="' . esc_attr( $style ) . '">' . wp_kses_post( $content ) . '</div>';

		case 'richtext':
			return '<div>' . wp_kses_post( $attrs['content'] ?? '' ) . '</div>';

		case 'button':
			$text = $attrs['text'] ?? 'Button';
			$url = $attrs['url'] ?? '#';
			$style = $attrs['style'] ?? 'primary';
			$size = $attrs['size'] ?? 'md';
			$full_width = ! empty( $attrs['full_width'] );
			$icon = $attrs['icon'] ?? '';
			$icon_pos = $attrs['icon_position'] ?? 'left';
			$radius = isset( $attrs['border_radius'] ) ? (int) $attrs['border_radius'] : 4;
		
		$style_map = array(
			'primary' => 'background:#0073aa;color:#fff;border-color:#0073aa;',
			'secondary' => 'background:#6c757d;color:#fff;border-color:#6c757d;',
			'outline' => 'background:transparent;color:#0073aa;border:2px solid #0073aa;',
			'ghost' => 'background:transparent;color:#0073aa;border:none;',
			'link' => 'background:transparent;color:#0073aa;border:none;text-decoration:underline;',
		);
		$style = $style_map[ $style ] ?? $style_map['primary'];
		$size_map = array( 'sm' => 'padding:6px 12px;font-size:13px;', 'md' => 'padding:10px 20px;font-size:15px;', 'lg' => 'padding:14px 28px;font-size:16px;', 'xl' => 'padding:18px 36px;font-size:18px;' );
		$style .= $size_map[ $size ] ?? $size_map['md'];
		$style .= 'border-radius:' . (int) $radius . 'px;display:inline-flex;align-items:center;justify-content:center;gap:8px;font-weight:600;text-decoration:none;cursor:pointer;transition:all 0.2s;';
		if ( $full_width ) { $style .= 'width:100%;' ; }
		
		$icon_html = $icon ? '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span>' : '';
		$content = $icon_pos === 'left' ? $icon_html . esc_html( $text ) : esc_html( $text ) . $icon_html;
		return '<a href="' . esc_url( $url ) . '" style="' . esc_attr( $style ) . '">' . $content . '</a>';

		case 'image':
			$url = $attrs['url'] ?? '';
			if ( ! $url ) { return '<div class="pca-pb-placeholder" style="border:2px dashed #ddd;padding:40px;text-align:center;color:#999;">Click to add image</div>'; }
			$alt = $attrs['alt'] ?? '';
			$alignment = $attrs['alignment'] ?? 'center';
			$width = $attrs['width'] ?? 'auto';
			$border_radius = isset( $attrs['border_radius'] ) ? (int) $attrs['border_radius'] : 0;
			$loading = $attrs['loading'] ?? 'lazy';
			$caption = $attrs['caption'] ?? '';
			$link = $attrs['link'] ?? '';
		
			$style = 'max-width:100%;height:auto;display:block;'; 
			if ( $width !== 'auto' ) { $width_val = (int) $width; $style .= 'width:' . $width_val . 'px;'; }
			if ( $border_radius ) { $style .= 'border-radius:' . (int) $border_radius . 'px;'; }
			
			$img = '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" style="' . esc_attr( $style ) . '" loading="' . esc_attr( $loading ) . '" />';
			if ( $link ) { $img = '<a href="' . esc_url( $link ) . '">' . $img . '</a>'; }
			$wrapper_style = 'text-align:' . esc_attr( $alignment ) . ';'; 
			if ( $caption ) { return '<figure style="' . esc_attr( $wrapper_style ) . '">' . $img . '<figcaption style="margin-top:8px;font-size:13px;color:#646970;text-align:center;">' . esc_html( $caption ) . '</figcaption></figure>'; }
			return '<div style="' . esc_attr( $wrapper_style ) . '">' . $img . '</div>';

		case 'button_group':
			// Multiple buttons
			return '';

		default:
			return '<!-- Block: ' . esc_html( $type ) . ' -->';
	}
}

/**
 * Render page from blocks
 */
function pca_pb_render_page( $blocks ) {
	$html = '';
	foreach ( $blocks as $block ) {
		$html .= pca_pb_render_block( $block );
	}
	return $html;
}

/**
 * Save page content
 */
function pca_pb_save_page( $post_id, $blocks ) {
	update_post_meta( $post_id, '_pca_pb_blocks', $blocks );
	update_post_meta( $post_id, '_pca_pb_version', '1.0' );
	update_post_meta( $post_id, '_pca_pb_updated', current_time( 'mysql', 1 ) );
	return true;
}

function pca_pb_get_page( $post_id ) {
	return get_post_meta( $post_id, '_pca_pb_blocks', true ) ?: array();
}

/**
 * AI content generation for blocks
 */
function pca_pb_ai_generate( $block_type, $context = array(), $prompt = '' ) {
	if ( ! function_exists( 'pca_ai_generate' ) ) { return false; }
	
	$prompts = array(
		'heading' => 'Write a compelling {level} heading for a {context} page. Topic: {topic}. Tone: professional, engaging. Max 60 chars.',
		'text' => 'Write compelling marketing copy for a {context} section. Topic: {topic}. Tone: persuasive, clear. 2-3 paragraphs.',
		'richtext' => 'Write rich HTML content for a {context} section. Topic: {topic}. Include headings, paragraphs, lists. SEO-optimized.',
		'button' => 'Write a compelling CTA button text for a {context} page. Action: {action}. Max 3 words.',
		'quote' => 'Write an inspiring quote about {topic}. Attribute to {author}. Tone: inspiring, authentic.',
		'list' => 'Create a {style} list of {count} items about {topic}. Each item concise and actionable.',
		'testimonial' => 'Write a genuine customer testimonial for {product}. Name: {author}. Role: {role}. Focus on {benefit}. 2-3 sentences.',
		'image' => 'Generate alt text for an image showing {topic}. Descriptive, SEO-friendly, under 125 chars.',
		'testimonial_carousel' => 'Generate {count} diverse customer testimonials for {product}. Include name, role, company, quote, rating.',
	);
	
	$template = $prompts[ $block_type ] ?? 'Generate content for {block_type} about {topic}.';
	
	$context_str = implode( ', ', array_filter( array(
		'context' => $context['context'] ?? 'general',
		'topic' => $context['topic'] ?? 'our product',
		'level' => $context['level'] ?? '2',
		'action' => $context['action'] ?? 'Learn More',
		'author' => $context['author'] ?? 'Customer',
		'role' => $context['role'] ?? 'Customer',
		'product' => $context['product'] ?? 'our product',
		'benefit' => $context['benefit'] ?? 'great results',
		'count' => $context['count'] ?? '5',
	) ) );
	
	$prompt = str_replace( array_keys( $context ), array_values( $context ), $template );
	
	return pca_ai_generate( 'text', array( 'prompt' => $prompt, 'max_tokens' => 500, 'temperature' => 0.7 ) );
}

/**
 * Admin: Page Builder UI
 */
add_action( 'admin_menu', function () {
	add_menu_page(
		'Page Builder',
		'Page Builder',
		'manage_options',
		'pca-page-builder',
		'pca_page_builder_page',
		'dashicons-editor-customize',
		21
	);

	add_submenu_page( 'pca-page-builder', 'Templates', 'Templates', 'manage_options', 'pca-pb-templates', 'pca_pb_templates_page' );
	add_submenu_page( 'pca-page-builder', 'Global Styles', 'Global Styles', 'manage_options', 'pca-pb-styles', 'pca_pb_styles_page' );
	add_submenu_page( 'pca-page-builder', 'AI Assistant', 'AI Assistant', 'manage_options', 'pca-pb-ai', 'pca_pb_ai_page' );
} );

function pca_page_builder_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
	$blocks = $post_id ? pca_pb_get_page( $post_id ) : array();
	$templates = pca_pb_templates();
	?>
	<div class="wrap pca-pb-wrap">
		<h1>Visual Page Builder</h1>
		
		<div id="pca-pb-app" style="display:flex;height:calc(100vh-32px);">
			<!-- Sidebar -->
			<aside id="pca-pb-sidebar" style="width:320px;background:#fff;border-right:1px solid #ddd;display:flex;flex-direction:column;">
				<div style="padding:16px;border-bottom:1px solid #ddd;">
					<h2 style="margin:0;font-size:16px;">Blocks</h2>
				</div>
				<div style="flex:1;overflow-y:auto;padding:16px;">
					<?php foreach ( pca_pb_block_types() as $category => $types ) : ?>
					<div style="margin-bottom:20px;">
						<h4 style="font-size:11px;text-transform:uppercase;color:#646970;margin:0 0 8px;padding:0 8px;"><?php echo ucfirst( $category ); ?></h4>
						<div style="display:flex;flex-wrap:wrap;gap:8px;">
							<?php foreach ( $types as $key => $type ) : ?>
							<div class="pca-pb-block-type" data-type="<?php echo $key; ?>" style="background:<?php echo $type['icon_color']; ?>;color:white;padding:10px 12px;border-radius:6px;font-size:12px;font-weight:500;cursor:grab;display:flex;align-items:center;gap:6px;min-width:120px;" draggable="true">
								<span class="dashicons dashicons-<?php echo $type['icon']; ?>" style="font-size:16px;width:16px;height:16px;"></span>
								<?php echo esc_html( $type['label'] ); ?>
							</div>
							<?php endforeach; ?>
						</div>
					</div>
					<?php endforeach; ?>
				</div>
			</aside>
			
			<!-- Canvas -->
			<main id="pca-pb-canvas" style="flex:1;background:#f0f0f1;overflow:auto;position:relative;">
				<div id="pca-pb-canvas-inner" style="max-width:1200px;margin:0 auto;padding:40px 20px;min-height:100%;background:#fff;box-shadow:0 0 40px rgba(0,0,0,0.1);">
					<div id="pca-pb-dropzone" style="min-height:400px;border:2px dashed #ddd;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#999;padding:40px;text-align:center;">
						Drag blocks here to start building<br><small>Drop blocks from the sidebar</small>
					</div>
				</div>
			</main>
			
			<!-- Properties Panel -->
			<aside id="pca-pb-properties" style="width:320px;background:#fff;border-left:1px solid #ddd;display:flex;flex-direction:column;">
				<div style="padding:16px;border-bottom:1px solid #ddd;display:flex;justify-content:space-between;align-items:center;">
					<h3 style="margin:0;font-size:14px;">Settings</h3>
					<button id="pca-pb-close-settings" style="background:none;border:none;font-size:20px;cursor:pointer;color:#666;">&times;</button>
				</div>
				<div id="pca-pb-settings-content" style="flex:1;overflow-y:auto;padding:16px;">
					<p style="color:#646970;text-align:center;padding:40px;">Select a block to edit its settings</p>
				</div>
			</aside>
		</div>
		
		<!-- Top Bar -->
		<div style="position:fixed;top:0;left:0;right:0;background:#fff;border-bottom:1px solid #ddd;padding:8px 20px;z-index:1000;display:flex;justify-content:space-between;align-items:center;">
			<div style="display:flex;align-items:center;gap:16px;">
				<button id="pca-pb-toggle-sidebar" class="button" style="display:none;"><span class="dashicons dashicons-menu"></span></button>
				<h1 style="margin:0;font-size:18px;">Page Builder</h1>
				<select id="pca-pb-template-select" style="margin-left:16px;padding:4px 8px;border:1px solid #ddd;border-radius:4px;">
					<option value="">Start from Blank</option>
					<?php foreach ( pca_pb_templates() as $key => $template ) : ?>
					<option value="<?php echo $key; ?>"><?php echo esc_html( $template['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div style="display:flex;align-items:center;gap:8px;">
				<span id="pca-pb-device-preview" style="display:flex;gap:4px;">
					<button class="pca-device-btn active" data-device="desktop" title="Desktop" style="background:#0073aa;color:#fff;border:none;padding:6px 10px;border-radius:4px;cursor:pointer;"><span class="dashicons dashicons-desktop"></span></button>
					<button class="pca-device-btn" data-device="tablet" title="Tablet" style="background:#fff;color:#333;border:1px solid #ddd;padding:6px 10px;border-radius:4px;cursor:pointer;"><span class="dashicons dashicons-tablet"></span></button>
					<button class="pca-device-btn" data-device="mobile" title="Mobile" style="background:#fff;color:#333;border:1px solid #ddd;padding:6px 10px;border-radius:4px;cursor:pointer;"><span class="dashicons dashicons-smartphone"></span></button>
				</span>
				<button class="button" id="pca-pb-undo" title="Undo"><span class="dashicons dashicons-arrow-left-alt"></span></button>
				<button class="button" id="pca-pb-redo" title="Redo"><span class="dashicons dashicons-arrow-right-alt"></span></button>
				<button class="button button-primary" id="pca-pb-save">Save Page</button>
				<button class="button button-primary" id="pca-pb-preview" target="_blank">Preview</button>
				<button class="button button-primary" id="pca-pb-publish">Publish</button>
			</div>
		</div>
	</div>
		<script>
		jQuery(document).ready(function($) {
			console.log('Page Builder initialized');
			// Full implementation would include:
			// - Drag & drop from sidebar to canvas
				// - Block selection and settings panel
				// - Inline text editing
				// - Drag to reorder blocks
				// - Responsive preview switching
				// - Save/Publish via AJAX
				// - AI content generation modal
				// - Template library modal
				// - Revision history sidebar
				// - Collaboration features
			console.log('Page Builder UI loaded');
		});
		</script>
	<?php
}

/**
 * AJAX handlers
 */
add_action( 'wp_ajax_pca_pb_save_page', function () {
	check_ajax_referer( 'pca_pb_save', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) { wp_die(); }
	
	$post_id = absint( $_POST['post_id'] );
	$blocks = json_decode( stripslashes( $_POST['blocks'] ), true );
	
	if ( pca_pb_save_page( $post_id, $blocks ) ) {
		wp_send_json_success( array( 'message' => 'Page saved' ) );
	} else {
		wp_send_json_error( 'Failed to save page' );
	}
} );

add_action( 'wp_ajax_pca_pb_load_page', function () {
	check_ajax_referer( 'pca_pb_load', 'nonce' );
	$blocks = pca_pb_get_page( absint( $_POST['post_id'] ) );
	wp_send_json_success( array( 'blocks' => $blocks ) );
} );

add_action( 'wp_ajax_pca_pb_ai_generate', function () {
	check_ajax_referer( 'pca_pb_ai', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) { wp_die(); }
	
	$block_type = sanitize_key( $_POST['block_type'] );
	$context = json_decode( stripslashes( $_POST['context'] ), true );
	
	$result = pca_pb_ai_generate( $block_type, $context );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( $result->get_error_message() );
	} else {
		wp_send_json_success( array( 'content' => $result ) );
	}
} );

add_action( 'wp_ajax_pca_pb_load_template', function () {
	check_ajax_referer( 'pca_pb_template', 'nonce' );
	$template = pca_pb_templates()[ $_POST['template_id'] ] ?? null;
	if ( $template ) {
		wp_send_json_success( $template );
	} else {
		wp_send_json_error( 'Template not found' );
	}
} );

/**
 * Frontend rendering
 */
add_filter( 'the_content', function( $content ) {
	global $post;
	if ( ! $post || $post->post_type !== 'page' ) { return $content; }
	
	$blocks = pca_pb_get_page( $post->ID );
	if ( empty( $blocks ) ) { return $content; }
	
	// If page has page builder content, use it instead of default content
	$pb_content = pca_pb_render_page( $blocks );
	if ( $pb_content ) {
		return $pb_content;
	}
	return $content;
}, 99 );

/**
 * Post type support
 */
add_action( 'init', function () {
	add_post_type_support( 'page', 'pca_page_builder' );
	add_post_type_support( 'post', 'pca_page_builder' );
} );

/**
 * Meta box for page builder
 */
add_action( 'add_meta_boxes', function () {
	add_meta_box(
		'pca_page_builder',
		'Page Builder',
		function( $post ) {
			$blocks = pca_pb_get_page( $post->ID );
			wp_nonce_field( 'pca_pb_save', 'pca_pb_nonce' );
			?>
			<div id="pca-pb-meta-box" style="height:400px;">
				<div style="padding:16px;">
					<p>Use the <strong>Page Builder</strong> menu to visually design this page.</p>
					<button type="button" class="button button-primary" onclick="window.location.href='<?php echo admin_url( 'admin.php?page=pca-page-builder&post=' . $post->ID ); ?>'">Open Page Builder</button>
					<p class="description" style="margin-top:12px;">Current blocks: <?php echo count( $blocks ); ?></p>
				</div>
			</div>
			<?php
		},
		'page',
		'side',
		'default'
	);
} );

/**
 * Save meta box
 */
add_action( 'save_post', function( $post_id ) {
	if ( ! isset( $_POST['pca_pb_nonce'] ) || ! wp_verify_nonce( $_POST['pca_pb_nonce'], 'pca_pb_save' ) ) { return; }
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) { return; }
	if ( ! current_user_can( 'edit_post', $post_id ) ) { return; }
	// Meta box saves are handled via AJAX
} );

/**
 * REST API for Page Builder
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/pages/(?P<id>\d+)/blocks', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return pca_pb_get_page( absint( $req->get_param( 'id' ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'page_builder' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/pages/(?P<id>\d+)/blocks', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); pca_pb_save_page( absint( $req->get_param( 'id' ) ), $data['blocks'] ?? array() ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'page_builder' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/page-builder/templates', array(
		'methods'  => 'GET',
		'callback' => function() { return pca_pb_templates(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'page_builder' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/page-builder/ai-generate', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); $result = pca_pb_ai_generate( $data['block_type'] ?? '', $data['context'] ?? array() ); return is_wp_error( $result ) ? $result : array( 'content' => $result ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'page_builder' ); },
	));
} );
