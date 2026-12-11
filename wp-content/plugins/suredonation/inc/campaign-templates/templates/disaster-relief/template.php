<?php
/**
 * "Disaster Relief" campaign template.
 *
 * @package SureDonation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'id'                   => 'disaster-relief',
	'name'                 => __( 'Disaster Relief', 'suredonation' ),
	'category'             => __( 'Emergency', 'suredonation' ),
	'description'          => __( 'Rally urgent support for communities hit by a disaster.', 'suredonation' ),
	/* translators: "Millbrook" is a fictional town; keep it the same in the title and description. */
	'campaign_title'       => __( 'Flood relief for the people of Millbrook', 'suredonation' ),
	/* translators: "Millbrook" is a fictional town; keep it the same in the title and description. */
	'campaign_description' => __( 'Flash floods have forced hundreds of Millbrook families from their homes. Your donation provides emergency shelter, clean water, and food in the first critical weeks.', 'suredonation' ),
	'goal_type'            => 'raised_amount',
	'goal_amount'          => 25000,
	'story'                => [
		[
			'type' => 'paragraph',
			'text' => __( 'On the night of the storm, the river rose faster than anyone expected. Homes, the primary school, and the town\'s only grocery store flooded, and many families left with only what they could carry.', 'suredonation' ),
		],
		[
			'type' => 'paragraph',
			'text' => __( 'Volunteers are running a shelter at the community center. The greatest needs right now are clean water, hot meals, hygiene kits, and temporary housing for families whose homes are unsafe.', 'suredonation' ),
		],
		[
			'type' => 'heading',
			'text' => __( 'How your donation helps', 'suredonation' ),
		],
		[
			'type'  => 'list',
			'items' => [
				__( 'Emergency shelter and bedding', 'suredonation' ),
				__( 'Clean drinking water and hot meals', 'suredonation' ),
				__( 'Hygiene kits and baby supplies', 'suredonation' ),
				__( 'Cleanup and repairs once the water recedes', 'suredonation' ),
			],
		],
		[
			'type' => 'paragraph',
			'text' => __( 'Please give what you can and share this page with friends and family.', 'suredonation' ),
		],
	],
	'get_form_blocks'      => static function () {
		return \SureDonation\Inc\Campaign_Templates\Campaign_Templates::build_form_blocks(
			[
				'amounts'     => [ 25, 50, 100, 500 ],
				'button_text' => __( 'Donate now', 'suredonation' ),
			]
		);
	},
	'get_page_blocks'      => static function ( $ctx ) {
		return \SureDonation\Inc\Campaigns\Campaign_Page::get_default_layout(
			(int) ( $ctx['campaign_id'] ?? 0 ),
			\SureDonation\Inc\Campaign_Templates\Campaign_Templates::build_story_blocks( (array) ( $ctx['story'] ?? [] ) )
		);
	},
];
