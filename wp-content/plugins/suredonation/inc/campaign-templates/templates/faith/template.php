<?php
/**
 * "Faith / Place of Worship" campaign template.
 *
 * @package SureDonation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'id'                   => 'faith',
	'name'                 => __( 'Faith / Place of Worship', 'suredonation' ),
	'category'             => __( 'Faith', 'suredonation' ),
	'description'          => __( 'Collect offerings and donations for your congregation.', 'suredonation' ),
	/* translators: "Grace Community Church" is a fictional church; keep it the same in the title and story. */
	'campaign_title'       => __( 'Help repair the roof at Grace Community Church', 'suredonation' ),
	'campaign_description' => __( 'After more than 40 years, our church roof is leaking. Your gift keeps our doors open for weekly services, the food bank, and the youth activities our neighborhood relies on.', 'suredonation' ),
	'goal_type'            => 'raised_amount',
	'goal_amount'          => 10000,
	'story'                => [
		[
			'type' => 'paragraph',
			/* translators: "Grace Community Church" is a fictional church; keep it the same in the title and story. */
			'text' => __( 'For over 40 years, Grace Community Church has been a place to worship, gather, and serve. Every week the building hosts services, a community food bank that feeds more than 150 families, and a homework club for local kids.', 'suredonation' ),
		],
		[
			'type' => 'paragraph',
			'text' => __( 'The roof has begun leaking into the fellowship hall, and contractors say it must be replaced before the next rainy season. We are asking our congregation and neighbors to help protect a space that serves so many.', 'suredonation' ),
		],
		[
			'type' => 'heading',
			'text' => __( 'How your donation helps', 'suredonation' ),
		],
		[
			'type'  => 'list',
			'items' => [
				__( 'Replacing the roof over the main hall and fellowship hall', 'suredonation' ),
				__( 'Repairing water damage to walls and floors', 'suredonation' ),
				__( 'Keeping the food bank and youth activities running during repairs', 'suredonation' ),
			],
		],
		[
			'type' => 'paragraph',
			'text' => __( 'Thank you for your generosity and your prayers.', 'suredonation' ),
		],
	],
	'get_form_blocks'      => static function () {
		return \SureDonation\Inc\Campaign_Templates\Campaign_Templates::build_form_blocks(
			[
				'amounts'     => [ 25, 50, 100, 250 ],
				'button_text' => __( 'Give', 'suredonation' ),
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
