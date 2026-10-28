<?php

declare( strict_types = 1 );

namespace MediaWiki\Extension\Mustache\Parsoid;

use Wikimedia\Parsoid\DOM\Element;
use Wikimedia\Parsoid\DOM\Node;
use Wikimedia\Parsoid\Ext\DOMProcessor;
use Wikimedia\Parsoid\Ext\ParsoidExtensionAPI;
use Wikimedia\Parsoid\Utils\DOMCompat;
use Wikimedia\Parsoid\Utils\DOMDataUtils;
use Wikimedia\Parsoid\Utils\WTUtils;

/**
 * Removes every once=last rendering except the last one in document order.
 */
class MustacheOnceLastProcessor extends DOMProcessor {

	/** @inheritDoc */
	public function wtPostprocess( ParsoidExtensionAPI $extApi, Node $root, array $options ): void {
		$lastNodes = [];
		foreach ( DOMCompat::querySelectorAll( $root, '[typeof~="mw:Extension/mustache-rendered"]' ) as $node ) {
			$dataMw = DOMDataUtils::getDataMw( $node );
			if ( $dataMw->getExtAttrib( 'last' ) !== '1' ) {
				continue;
			}
			$group = $dataMw->getExtAttrib( 'id' );
			// Every node removes the previous node so that only the last occurrence remains
			if ( isset( $lastNodes[$group] ) ) {
				self::emptyRendering( $lastNodes[$group] );
			}
			$lastNodes[$group] = $node;
		}
	}

	/**
	 * Replace the rendering tag with an empty span that keeps the original attributes for VE.
	 */
	private static function emptyRendering( Element $node ): void {
		$span = $node->ownerDocument->createElement( 'span' );
		foreach ( DOMCompat::attributes( $node ) as $name => $value ) {
			$span->setAttribute( $name, $value );
		}
		$node->parentNode->insertBefore( $span, $node );
		foreach ( WTUtils::getAboutSiblings( $node, DOMCompat::getAttribute( $node, 'about' ) ) as $sibling ) {
			DOMCompat::remove( $sibling );
		}
	}
}
