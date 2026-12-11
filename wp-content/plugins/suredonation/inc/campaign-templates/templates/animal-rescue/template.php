<?php
/**
 * "Animal Rescue" campaign template.
 *
 * @package SureDonation
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return [
	'id'                   => 'animal-rescue',
	'name'                 => __( 'Animal Rescue', 'suredonation' ),
	'category'             => __( 'Animal', 'suredonation' ),
	'description'          => __( 'Raise funds to rescue, shelter, and care for animals.', 'suredonation' ),
	/* translators: "Paws & Hearts" is a fictional shelter name; keep it the same in the title, description and story. */
	'campaign_title'       => __( 'Help Paws & Hearts rescue more animals', 'suredonation' ),
	/* translators: "Paws & Hearts" is a fictional shelter name; keep it the same in the title, description and story. */
	'campaign_description' => __( 'Paws & Hearts is a volunteer-run shelter that rescues abandoned dogs and cats. Your gift pays for food, vet care, and everything they need to find a forever home.', 'suredonation' ),
	'goal_type'            => 'raised_amount',
	'goal_amount'          => 8000,
	'story'                => [
		[
			'type' => 'paragraph',
			/* translators: "Paws & Hearts" is a fictional shelter name; keep it the same in the title, description and story. */
			'text' => __( 'Paws & Hearts takes in animals found injured, sick, or abandoned by the roadside. Each one gets a vet check, vaccinations, and a warm place to sleep until the right family comes along.', 'suredonation' ),
		],
		[
			'type' => 'paragraph',
			'text' => __( 'More animals are arriving than ever, and costs have risen with them. Vet bills keep climbing, and more of the animals in our care are seniors or have special needs, so they need extra time to find a home.', 'suredonation' ),
		],
		[
			'type' => 'heading',
			'text' => __( 'How your donation helps', 'suredonation' ),
		],
		[
			'type'  => 'list',
			'items' => [
				__( 'Food and supplies for the animals in our care', 'suredonation' ),
				__( 'Vaccinations and spay/neuter surgeries', 'suredonation' ),
				__( 'Emergency treatment for injured animals', 'suredonation' ),
				__( 'Foster care for animals not yet ready for adoption', 'suredonation' ),
			],
		],
		[
			'type' => 'paragraph',
			'text' => __( 'Every donation gives an animal a second chance. Thank you for helping them find their way home.', 'suredonation' ),
		],
	],
	'get_form_blocks'      => static function () {
		return \SureDonation\Inc\Campaign_Templates\Campaign_Templates::build_form_blocks(
			[
				'amounts'     => [ 15, 30, 60, 100 ],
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
