<?php
/**
 * "Donate for a Cause" campaign template. The versatile general default.
 *
 * @package SureDonation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'id'                   => 'donate-for-a-cause',
	'name'                 => __( 'Donate for a Cause', 'suredonation' ),
	'category'             => __( 'General', 'suredonation' ),
	'description'          => __( 'A versatile campaign for any cause or nonprofit.', 'suredonation' ),
	'campaign_title'       => __( 'Bring clean water to village schools', 'suredonation' ),
	'campaign_description' => __( 'Thousands of children walk for hours each day for water that isn\'t safe to drink. Together we can install wells and filters at village schools so students stay healthy and in class.', 'suredonation' ),
	'goal_type'            => 'raised_amount',
	'goal_amount'          => 5000,
	'story'                => [
		[
			'type' => 'paragraph',
			'text' => __( 'In the villages we work with, children often spend hours a day collecting water instead of learning. When that water is unsafe, illness keeps them out of school for days at a time.', 'suredonation' ),
		],
		[
			'type' => 'paragraph',
			'text' => __( 'Local partners install wells and filtration systems right at the school, train staff to maintain them, and teach students about hygiene. One well can serve an entire school for years.', 'suredonation' ),
		],
		[
			'type' => 'heading',
			'text' => __( 'How your donation helps', 'suredonation' ),
		],
		[
			'type'  => 'list',
			'items' => [
				__( 'Drilling a well or installing a filtration system', 'suredonation' ),
				__( 'Handwashing stations and hygiene lessons', 'suredonation' ),
				__( 'Ongoing maintenance by trained local staff', 'suredonation' ),
			],
		],
		[
			'type' => 'paragraph',
			'text' => __( 'Your donation is a gift of health and education. Thank you for being part of it.', 'suredonation' ),
		],
	],
	'get_form_blocks'      => static function () {
		return \SureDonation\Inc\Campaign_Templates\Campaign_Templates::build_form_blocks(
			[
				'amounts'     => [ 25, 50, 100, 250 ],
				'button_text' => __( 'Donate', 'suredonation' ),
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
