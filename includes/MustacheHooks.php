<?php

namespace MediaWiki\Extension\Mustache;

use MediaWiki\Context\RequestContext;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\ParserOptions;
use MediaWiki\Parser\PPFrame;
use MediaWiki\Tidy\TidyDriverBase;
use WeakMap;

class MustacheHooks {

	/** @var WeakMap<Parser, array<string, string>> */
	private WeakMap $transcludedHtmlPages; // Imitates the pattern in Cite and Scribunto

	/** @var WeakMap<Parser, array<string, int>> */
	private WeakMap $numRenderings; // For tracking |once=last tags

	public function __construct(
		private readonly MustacheRenderer $renderer,
		private readonly TidyDriverBase $tidy
	) {
		$this->transcludedHtmlPages = new WeakMap();
		$this->numRenderings = new WeakMap();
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

		if ( $parser->getOptions()->getOption( 'mustacheSafeMode' ) ) {
			return '';
		}

		$once = MustacheUtils::getArgs( $args, $frame )['once'] ?? '';
		if ( $once === 'last' || wfStringToBool( $once ) ) {
			// Template expansion cache would repeat the strip marker of the tag
			$frame->setVolatile();
		}
		$key = $result['title']->getPrefixedDBkey();
		$pages = $this->transcludedHtmlPages[$parser] ?? [];
		if ( !isset( $pages[$key] ) ) {
			$html = $this->tidy->tidy( $result['content'] );
			$pages[$key] = $this->renderer->storeForOutput( $html, $once === 'last' );
			$this->transcludedHtmlPages[$parser] = $pages;
		} elseif ( wfStringToBool( $once ) ) {
			return '';
		}
		return [ $pages[$key], 'noparse' => false ];
	}

	public function renderStored( ?string $content, array $attribs, Parser $parser ): array {
		$id = $attribs['id'] ?? '';
		$html = MustacheStorage::get( $id ) ?? '';
		if ( ( $attribs['last'] ?? '' ) !== '1' ) {
			return [ $html, 'markerType' => 'nowiki' ];
		}
		// Evaluated at unstrip time, once every occurrence has been counted
		$counts = $this->numRenderings[$parser] ?? [];
		$occurrence = ( $counts[$id] ?? 0 ) + 1;
		$counts[$id] = $occurrence;
		$this->numRenderings[$parser] = $counts;
		return [
			fn () => ( $this->numRenderings[$parser][$id] ?? null ) === $occurrence ? $html : '',
			'markerType' => 'nowiki',
		];
	}

	public function onParserOptionsRegister( array &$defaults, array &$inCacheKey, array &$lazyLoad ): void {
		$defaults['mustacheSafeMode'] = false;
		$inCacheKey['mustacheSafeMode'] = true;
		$lazyLoad['mustacheSafeMode'] = static fn ( ParserOptions $options ): bool =>
			RequestContext::getMain()->getRequest()->getBool( 'safemode' );
	}

	public function onParserClearState( Parser $parser ): void {
		unset( $this->transcludedHtmlPages[$parser] );
		unset( $this->numRenderings[$parser] );
	}
}
