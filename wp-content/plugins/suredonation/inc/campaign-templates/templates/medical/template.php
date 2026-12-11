<?php
/**
 * "Medical Fundraiser" campaign template.
 *
 * @package SureDonation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'id'                   => 'medical',
	'name'                 => __( 'Medical Fundraiser', 'suredonation' ),
	'category'             => __( 'Medical', 'suredonation' ),
	'description'          => __( 'Raise funds for treatment, surgery, or medical bills.', 'suredonation' ),
	/* translators: "Maya" is a fictional name; keep it the same in the title, description and story. */
	'campaign_title'       => __( 'Help Maya beat leukemia', 'suredonation' ),
	/* translators: "Maya" is a fictional name; keep it the same in the title, description and story. */
	'campaign_description' => __( 'Maya is 7 and was just diagnosed with leukemia. Your gift helps her family cover treatment, travel, and time off work while she fights.', 'suredonation' ),
	'goal_type'            => 'raised_amount',
	'goal_amount'          => 10000,
	'story'                => [
		[
			'type' => 'paragraph',
			/* translators: "Maya" is a fictional name; keep it the same in the title, description and story. */
			'text' => __( 'Maya\'s parents noticed she was tired all the time and bruising easily. Within a week, doctors at the children\'s hospital confirmed leukemia, and Maya started chemotherapy the next day.', 'suredonation' ),
		],
		[
			'type' => 'paragraph',
			'text' => __( 'Her treatment plan runs for more than two years. Part of it is covered, but prescriptions, a two-hour drive to every appointment, and lost income are not. Her dad has taken unpaid leave to stay with her at the hospital.', 'suredonation' ),
		],
		[
			'type' => 'heading',
			'text' => __( 'How your donation helps', 'suredonation' ),
		],
		[
			'type'  => 'list',
			'items' => [
				__( 'Medicines and treatment costs', 'suredonation' ),
				__( 'Fuel and parking for hospital visits', 'suredonation' ),
				__( 'Household bills while her dad is on leave', 'suredonation' ),
				__( 'A fund for the treatments ahead', 'suredonation' ),
			],
		],
		[
			'type' => 'paragraph',
			'text' => __( 'She loves drawing horses and can\'t wait to get back to school. Thank you for standing with her family.', 'suredonation' ),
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
