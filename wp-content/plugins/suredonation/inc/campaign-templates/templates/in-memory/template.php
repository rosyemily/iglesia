<?php
/**
 * "In Loving Memory" campaign template.
 *
 * @package SureDonation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'id'                   => 'in-memory',
	'name'                 => __( 'In Loving Memory', 'suredonation' ),
	'category'             => __( 'Memorial', 'suredonation' ),
	'description'          => __( 'A tribute campaign to honor a loved one.', 'suredonation' ),
	/* translators: "Robert Ellison", "Mr. Ellison" and "Westbrook Academy" are fictional; keep them consistent across the title, description and story. */
	'campaign_title'       => __( 'In loving memory of Robert Ellison', 'suredonation' ),
	/* translators: "Robert Ellison", "Mr. Ellison" and "Westbrook Academy" are fictional; keep them consistent across the title, description and story. */
	'campaign_description' => __( 'Robert taught music at Westbrook Academy for 32 years. In his memory, his family is raising funds for a scholarship that helps young musicians get their first instrument.', 'suredonation' ),
	'goal_type'            => 'raised_amount',
	'goal_amount'          => 5000,
	'story'                => [
		[
			'type' => 'paragraph',
			/* translators: "Robert Ellison", "Mr. Ellison" and "Westbrook Academy" are fictional; keep them consistent across the title, description and story. */
			'text' => __( 'Robert passed away peacefully, surrounded by his family. To his students he was simply Mr. Ellison, the teacher who stayed late to tune a borrowed guitar and never let anyone quit after one bad recital.', 'suredonation' ),
		],
		[
			'type' => 'paragraph',
			'text' => __( 'He believed every child should get to make music, whether or not their family could afford an instrument. A scholarship in his name carries that belief forward.', 'suredonation' ),
		],
		[
			'type' => 'heading',
			'text' => __( 'How your donation helps', 'suredonation' ),
		],
		[
			'type'  => 'list',
			'items' => [
				__( 'Instruments for students who can\'t afford one', 'suredonation' ),
				__( 'Private lessons for scholarship recipients', 'suredonation' ),
				__( 'Repairs for the school\'s shared instruments', 'suredonation' ),
			],
		],
		[
			'type' => 'paragraph',
			'text' => __( 'Thank you for honoring him with us. Every gift, large or small, keeps the music playing.', 'suredonation' ),
		],
	],
	'get_form_blocks'      => static function () {
		return \SureDonation\Inc\Campaign_Templates\Campaign_Templates::build_form_blocks(
			[
				'amounts'     => [ 20, 50, 100, 250 ],
				'button_text' => __( 'Give in their memory', 'suredonation' ),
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
