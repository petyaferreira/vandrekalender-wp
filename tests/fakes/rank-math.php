<?php // phpcs:ignore WordPress.Files.FileName -- three small stand-ins for Rank Math classes, kept together in one file.
/**
 * Stand-ins for the Rank Math classes Vandrekalender_Rank_Math_Analytics
 * calls. Their answers come from $GLOBALS['vandrekalender_test_rank_math']:
 * 'module_active' and 'authorized' (bools), and 'synced' records the post IDs
 * handed to the Watcher.
 *
 * @package Vandrekalender
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Namespaces.DisallowCurlyBraceSyntax.Forbidden, Universal.Namespaces.OneDeclarationPerFile.MultipleFound, Generic.CodeAnalysis.UnusedFunctionParameter.Found -- stand-ins for three Rank Math classes in their own namespaces, with Rank Math's signatures.

namespace RankMath {

	/**
	 * Stand-in for RankMath\Helper.
	 */
	class Helper {

		/**
		 * Whether a Rank Math module is on.
		 *
		 * @param string $id Module ID.
		 * @return bool
		 */
		public static function is_module_active( $id ) {
			return ! empty( $GLOBALS['vandrekalender_test_rank_math']['module_active'] );
		}
	}
}

namespace RankMath\Google {

	/**
	 * Stand-in for RankMath\Google\Authentication.
	 */
	class Authentication {

		/**
		 * Whether a Google account is connected.
		 *
		 * @return bool
		 */
		public static function is_authorized() {
			return ! empty( $GLOBALS['vandrekalender_test_rank_math']['authorized'] );
		}
	}
}

namespace RankMath\Analytics {

	/**
	 * Stand-in for RankMath\Analytics\Watcher.
	 */
	class Watcher {

		/**
		 * The Watcher.
		 *
		 * @return Watcher
		 */
		public static function get() {
			return new self();
		}

		/**
		 * Records the post ID.
		 *
		 * @param int $post_id Post ID.
		 * @return void
		 */
		public function update_post_info( $post_id ) {
			$GLOBALS['vandrekalender_test_rank_math']['synced'][] = $post_id;
		}
	}
}
