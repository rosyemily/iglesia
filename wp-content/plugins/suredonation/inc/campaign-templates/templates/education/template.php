<?php
/**
 * "School / Education" campaign template. Goal by number of supporters.
 *
 * @package SureDonation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'id'                   => 'education',
	'name'                 => __( 'School / Education', 'suredonation' ),
	'category'             => __( 'Education', 'suredonation' ),
	'description'          => __( 'Fund a school project, club, or scholarship drive.', 'suredonation' ),
	/* translators: "Oakwood Primary School" is a fictional school; keep it the same in the title and description. */
	'campaign_title'       => __( 'Build a new library for Oakwood Primary School', 'suredonation' ),
	/* translators: "Oakwood Primary School" is a fictional school; keep it the same in the title and description. */
	'campaign_description' => __( 'Oakwood Primary School\'s library hasn\'t been updated in 15 years. Help us fill it with new books, cozy reading spaces, and tablets for research.', 'suredonation' ),
	'goal_type'            => 'donation_count',
	'goal_amount'          => 500,
	'story'                => [
		[
			'type' => 'paragraph',
			'text' => __( 'Many of the school\'s students struggle with reading, and most of the books on the shelves are older than they are. Teachers and the librarian are ready to change that, but the school budget covers only the basics.', 'suredonation' ),
		],
		[
			'type' => 'paragraph',
			'text' => __( 'This campaign will turn the library into a place students want to visit, with books that reflect their interests and the tools they need for school projects.', 'suredonation' ),
		],
		[
			'type' => 'heading',
			'text' => __( 'How your donation helps', 'suredonation' ),
		],
		[
			'type'  => 'list',
			'items' => [
				__( 'New books for every reading level', 'suredonation' ),
				__( 'Reading nooks and comfortable seating', 'suredonation' ),
				__( 'Tablets for research and reading apps', 'suredonation' ),
				__( 'An author visit to open the new library', 'suredonation' ),
			],
		],
		[
			'type' => 'paragraph',
			'text' => __( 'Every supporter brings us closer to the goal. Thank you for investing in our students.', 'suredonation' ),
		],
	],
	'get_form_blocks'      => static function () {
		return \SureDonation\Inc\Campaign_Templates\Campaign_Templates::build_form_blocks(
			[
				'amounts'     => [ 20, 50, 100 ],
				'button_text' => __( 'Support', 'suredonation' ),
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
