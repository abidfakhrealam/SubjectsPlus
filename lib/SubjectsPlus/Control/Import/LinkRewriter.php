<?php
namespace SubjectsPlus\Control\Import;

/**
 * Rewrites links while guides are imported (e.g. from LibGuides): remove an old proxy prefix,
 * point old catalogue links at a new discovery system. Institutions supply their own rules through
 * the "lgimport.link_rewriter" filter; the core default changes nothing.
 */
interface LinkRewriter {
	public function rewrite( string $url ): string;
}
