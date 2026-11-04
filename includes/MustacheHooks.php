<?php

namespace MediaWiki\Extension\Mustache;

use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;
use MediaWiki\Tidy\TidyDriverBase;

class MustacheHooks {

	/** @var array<string, string> */
	private array $transcludedHtmlPages = [];

	/** @var array<string, int> */
	private array $numRenderings = []; // For tracking |once=last tags

	public function __construct(
		private readonly MustacheRenderer $renderer,
		private readonly TidyDriverBase $tidy
	) {
	}

	public static function onRegistration(): void {
		define( 'CONTENT_MODEL_HTML', 'html' );
		define( 'CONTENT_MODEL_MUSTACHE', 'mustache' );
	}

	public function onParserFirstCallInit( Parser $parser ): void {
		$parser->setFunctionHook(
			'html',
			[
				$this,
				'renderHtml'
			],
			Parser::SFH_OBJECT_ARGS
		);
		$parser->setHook( 'mustache-rendered', [ $this, 'renderStored' ] );
	}

	public function renderHtml( Parser $parser, PPFrame $frame, array $args ): string|array {
		// Marker is only expanded properly in OT_HTML.
		// Do not use marker in other modes of expansion, such as subst and Special:ExpandTemplate.
		$outputType = $parser->getOutputType();
		// Parsoid expands parser functions with OT_PREPROCESS
		$isUsingParsoid = $outputType === OT_PREPROCESS && $parser->getOptions()->getUseParsoid();
		if ( $outputType !== Parser::OT_HTML && !$isUsingParsoid ) {
			return '{{#html:' . implode( '|', array_map( $frame->expand( ... ), $args ) ) . '}}';
		}

		$pageName = MustacheUtils::extractTemplateName( $args, $frame );
		$result = MustacheUtils::loadTemplateContent( $pageName, NS_HTML, $parser );

		if ( !$result['success'] ) {
			return MustacheUtils::formatTemplateError(
				$result['errorType'],
				$result['name'],
				'mustache-error-'
			);
		}

		$once = MustacheUtils::getArgs( $args, $frame )['once'] ?? '';
		if ( $once === 'last' || wfStringToBool( $once ) ) {
			// Template expansion cache would repeat the strip marker of the tag
			$frame->setVolatile();
		}
		$key = $result['title']->getPrefixedDBkey();
		if ( !isset( $this->transcludedHtmlPages[$key] ) ) {
			$html = $this->tidy->tidy( $result['content'] );
			$this->transcludedHtmlPages[$key] = $this->renderer->storeForOutput( $html, $once === 'last' );
		} elseif ( wfStringToBool( $once ) ) {
			return '';
		}
		return [ $this->transcludedHtmlPages[$key], 'noparse' => false ];
	}

	public function renderStored( ?string $content, array $attribs ): array {
		$id = $attribs['id'] ?? '';
		$html = MustacheStorage::get( $id ) ?? '';
		if ( ( $attribs['last'] ?? '' ) !== '1' ) {
			return [ $html, 'markerType' => 'nowiki' ];
		}
		// Evaluated at unstrip time, once every occurrence has been counted
		$this->numRenderings[$id] = ( $this->numRenderings[$id] ?? 0 ) + 1;
		$occurrence = $this->numRenderings[$id];
		return [
			fn () => $this->numRenderings[$id] === $occurrence ? $html : '',
			'markerType' => 'nowiki',
		];
	}

	public function onParserClearState( Parser $parser ): void {
		$this->transcludedHtmlPages = [];
	}
}
