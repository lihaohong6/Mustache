<?php

namespace MediaWiki\Extension\Mustache\Tests;

use MediaWiki\Extension\Mustache\MustacheHooks;
use MediaWiki\Extension\Mustache\MustacheRenderer;
use MediaWiki\Parser\Parser;
use MediaWiki\Parser\PPFrame;
use MediaWikiIntegrationTestCase;

class MustacheHookTest extends MediaWikiIntegrationTestCase {

	private MustacheHooks $hooks;

	protected function setUp(): void {
		parent::setUp();
		$this->setMwGlobals( 'wgLanguageCode', 'qqx' );
		$renderer = $this->createMock( MustacheRenderer::class );
		$this->hooks = new MustacheHooks( $renderer, $this->getServiceContainer()->get( 'Mustache.Tidy' ) );
	}

	/**
	 * @covers MediaWiki\Extension\Mustache\MustacheHooks::renderHtml
	 */
	public function testRenderHtmlWithNoTemplate() {
		$parser = $this->createMock( Parser::class );
		$parser->method( 'getOutputType' )->willReturn( Parser::OT_HTML );
		$frame = $this->createMock( PPFrame::class );
		$args = [];

		$result = $this->hooks->renderHtml( $parser, $frame, $args );

		$this->assertIsString( $result );
		$this->assertStringContainsString( '(mustache-error-no-template)', $result );
	}

	/**
	 * @covers MediaWiki\Extension\Mustache\MustacheHooks::renderHtml
	 */
	public function testRenderHtmlWithEmptyTemplateName() {
		$parser = $this->createMock( Parser::class );
		$parser->method( 'getOutputType' )->willReturn( Parser::OT_HTML );
		$frame = $this->createMock( PPFrame::class );
		$args = [ '' ];

		$frame->expects( $this->once() )
			->method( 'expand' )
			->with( $args[0] )
			->willReturn( '' );

		$result = $this->hooks->renderHtml( $parser, $frame, $args );

		$this->assertIsString( $result );
		$this->assertStringContainsString( '(mustache-error-no-template)', $result );
	}

	/**
	 * @covers MediaWiki\Extension\Mustache\MustacheHooks::renderHtml
	 */
	public function testRenderHtmlWithInvalidTemplateName() {
		$parser = $this->createMock( Parser::class );
		$parser->method( 'getOutputType' )->willReturn( Parser::OT_HTML );
		$frame = $this->createMock( PPFrame::class );
		$args = [ 'Invalid>Name' ];

		$frame->expects( $this->once() )
			->method( 'expand' )
			->with( $args[0] )
			->willReturn( 'Invalid>Name' );

		$result = $this->hooks->renderHtml( $parser, $frame, $args );

		$this->assertIsString( $result );
		$this->assertStringContainsString( '(mustache-error-invalid-template: ', $result );
		$this->assertStringContainsString( 'Invalid&gt;Name', $result );
	}
}
