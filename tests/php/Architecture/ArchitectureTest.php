<?php

namespace CommonsBooking\Tests\Architecture;

use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

final class ArchitectureTest {

	public function test_only_repository_can_call_model(): Rule {
		return PHPat::rule()
			->classes(
				Selector::AllOf(
					Selector::all(),
					Selector::Not( Selector::inNamespace( 'CommonsBooking\Repository' ) )
				)
			)
			->shouldNot()
			->dependOn()
			->classes( Selector::inNamespace( 'CommonsBooking\Model' ) )
			->because( 'Only repositories may use models' );
	}

	public function test_only_wordpress_api_view_or_service_can_call_repository(): Rule {
		return PHPat::rule()
			->classes(
				Selector::AllOf(
					Selector::all(),
					Selector::NoneOf(
						Selector::inNamespace( 'CommonsBooking\Wordpress' ),
						Selector::inNamespace( 'CommonsBooking\API' ),
						Selector::inNamespace( 'CommonsBooking\View' ),
						Selector::inNamespace( 'CommonsBooking\Service' )
					)
				)
			)
			->shouldNot()
			->dependOn()
			->classes( Selector::inNamespace( 'CommonsBooking\Repository' ) )
			->because( 'Only WordPress, API, View, and Service may use repositories' );
	}

	public function test_model_does_not_depend_on_wordpress(): Rule {
		return PHPat::rule()
			->classes( Selector::inNamespace( 'CommonsBooking\Model' ) )
			->shouldNot()
			->dependOn()
			->classes( Selector::inNamespace( 'CommonsBooking\Wordpress' ) )
			->because( 'Models must not depend on WordPress or CPT classes' );
	}
}
