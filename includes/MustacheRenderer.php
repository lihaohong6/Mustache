<?php

namespace MediaWiki\Extension\Mustache;

use MediaWiki\Xml\Xml;

class MustacheRenderer {

	public function storeForOutput( string $html, bool $last ): string {
		$attribs = [
			'id' => MustacheStorage::store( $html ),
			'last' => $last ? '1' : '0'
		];
		return Xml::element( 'mustache-rendered', $attribs );
	}
}
