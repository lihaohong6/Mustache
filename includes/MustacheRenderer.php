<?php

namespace MediaWiki\Extension\Mustache;

use MediaWiki\Html\Html;
use MediaWiki\Parser\Parser;
use MediaWiki\Xml\Xml;

class MustacheRenderer {

	private const MARKER_SUFFIX = "_END";
	private const MARKER_PREFIX = "\xEF\xBF\xBCMUSTACHE_";

	public function storeForOutput( Parser $parser, string $html, bool $last = false, bool $inline = false ): string {
		// Parsoid needs a special tag.
		if ( $parser->getOptions()->getUseParsoid() ) {
			$id = MustacheStorage::store( $html );

			return Xml::element( 'mustache-rendered', [ 'id' => $id, 'last' => $last ? '1' : '0' ] );
		} else {
			$marker = Html::rawElement(
				$inline ? 'span' : 'div',
				[],
				self::MARKER_PREFIX . ( $last ? 'LAST_' : '' ) . wfRandomString( 16 ) . self::MARKER_SUFFIX
			);
			$parser->getOutput()->appendExtensionData( 'mustacheRenderings', $marker . '|' . $html );

			return $marker;
		}
	}
}
