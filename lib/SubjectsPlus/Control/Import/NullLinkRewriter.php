<?php
namespace SubjectsPlus\Control\Import;

/** Default: imported links are kept exactly as they are. */
final class NullLinkRewriter implements LinkRewriter {
	public function rewrite( string $url ): string {
		return $url;
	}
}
