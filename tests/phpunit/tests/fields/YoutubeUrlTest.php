<?php
/**
 * YouTube video ID detection in the URL of a YouTube field.
 *
 * @package UM\Tests
 */

/**
 * Class UM_Fields_YoutubeUrlTest
 *
 * @group fields
 * @covers ::um_youtube_video_id_from_url
 */
class UM_Fields_YoutubeUrlTest extends UM_UnitTestCase {

	/**
	 * @dataProvider data_urls
	 *
	 * @param string       $url      Field value.
	 * @param string|false $expected Video ID, or false when the URL isn't a YouTube video.
	 */
	public function test_video_id_from_url( $url, $expected ) {
		$this->assertSame( $expected, um_youtube_video_id_from_url( $url ) );
	}

	/**
	 * @return array
	 */
	public function data_urls() {
		return array(
			'watch'            => array( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ' ),
			'short link'       => array( 'https://youtu.be/dQw4w9WgXcQ', 'dQw4w9WgXcQ' ),
			'embed'            => array( 'https://www.youtube.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ' ),
			'old embed'        => array( 'https://youtube.com/v/dQw4w9WgXcQ', 'dQw4w9WgXcQ' ),
			'other host'       => array( 'https://example.com/embed/dQw4w9WgXcQ', false ),
			'look-alike host'  => array( 'https://youtube.com.example.com/embed/dQw4w9WgXcQ', false ),
			'embed without id' => array( 'https://www.youtube.com/embed/', false ),
		);
	}
}
