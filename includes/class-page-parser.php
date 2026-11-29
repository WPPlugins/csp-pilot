<?php
/**
 * Reads the resources a page loads from its HTML (and from style sheets).
 *
 * Pure PHP (needs the DOM extension for HTML). Nothing is executed and nothing is fetched here;
 * the parser only returns what the markup refers to. It sees what is in the delivered HTML, not what
 * scripts load later.
 *
 * phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Property names of the DOM API (nodeName, parentNode).
 *
 * @package CspPilot
 */

namespace CspPilot;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page parser.
 */
final class Page_Parser {

	/**
	 * Elements read per page (more are ignored and the result says so).
	 */
	const MAX_ELEMENTS = 5000;

	/**
	 * Resources collected per page.
	 */
	const MAX_RESOURCES = 1000;

	/**
	 * Upper bound of style sheets that are noted per page.
	 */
	const MAX_STYLESHEETS = 100;

	/**
	 * Is the DOM extension available?
	 *
	 * @return bool
	 */
	public static function is_available() {
		return class_exists( '\DOMDocument' );
	}

	/**
	 * Absolute URL of a reference found in markup.
	 *
	 * @param string $reference Value of src, href, action ...
	 * @param string $base      Absolute URL the reference is relative to.
	 * @return string Empty when the reference is not a fetched address (anchors, javascript:, mailto: ...).
	 */
	public static function resolve( $reference, $base ) {
		$reference = trim( (string) $reference );
		$reference = (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $reference );
		if ( '' === $reference || '#' === $reference[0] ) {
			return '';
		}
		if ( 1 === preg_match( '/^(javascript|mailto|tel|about|sms|ftp):/i', $reference ) ) {
			return '';
		}
		if ( 1 === preg_match( '/^(data|blob):/i', $reference ) ) {
			// The content of a data: address is of no interest and can be huge: keep the kind only.
			if ( 1 === preg_match( '/^data:([^;,]*)/i', $reference, $matches ) ) {
				return 'data:' . strtolower( substr( $matches[1], 0, 60 ) );
			}
			return 'blob:';
		}

		$reference = (string) preg_replace( '/#.*$/s', '', $reference );
		if ( 1 === preg_match( '#^[A-Za-z][A-Za-z0-9+.\-]*://#', $reference ) ) {
			return $reference;
		}

		$parts = Source_Matcher::parse_url_parts( $base );
		if ( null === $parts || '' === $parts['host'] ) {
			return '';
		}
		$default = isset( Source_Matcher::DEFAULT_PORTS[ $parts['scheme'] ] ) ? Source_Matcher::DEFAULT_PORTS[ $parts['scheme'] ] : 0;
		$origin  = $parts['scheme'] . '://' . $parts['host'] . ( $parts['port'] !== $default ? ':' . $parts['port'] : '' );

		if ( 0 === strpos( $reference, '//' ) ) {
			return $parts['scheme'] . ':' . $reference;
		}
		if ( '/' === $reference[0] ) {
			return $origin . self::normalize_path( $reference );
		}
		if ( '?' === $reference[0] ) {
			return $origin . $parts['path'] . $reference;
		}
		$directory = substr( $parts['path'], 0, (int) strrpos( $parts['path'], '/' ) + 1 );
		return $origin . self::normalize_path( $directory . $reference );
	}

	/**
	 * Removes "." and ".." segments from a path (the query string is kept).
	 *
	 * @param string $path Path, possibly followed by a query string.
	 * @return string
	 */
	private static function normalize_path( $path ) {
		$query = '';
		$pos   = strpos( $path, '?' );
		if ( false !== $pos ) {
			$query = substr( $path, $pos );
			$path  = substr( $path, 0, $pos );
		}
		$out = array();
		foreach ( explode( '/', $path ) as $segment ) {
			if ( '..' === $segment ) {
				array_pop( $out );
			} elseif ( '.' !== $segment ) {
				$out[] = $segment;
			}
		}
		$result = implode( '/', $out );
		if ( '' === $result || '/' !== $result[0] ) {
			$result = '/' . $result;
		}
		return $result . $query;
	}

	/**
	 * Candidate URLs of a srcset value.
	 *
	 * @param string $srcset Value.
	 * @return string[]
	 */
	public static function srcset_urls( $srcset ) {
		$urls = array();
		foreach ( explode( ',', (string) $srcset ) as $candidate ) {
			$candidate = trim( $candidate );
			if ( '' === $candidate ) {
				continue;
			}
			$pieces = preg_split( '/\s+/', $candidate );
			if ( is_array( $pieces ) && '' !== $pieces[0] ) {
				$urls[] = $pieces[0];
			}
		}
		return $urls;
	}

	/**
	 * Parses a page.
	 *
	 * @param string $html     HTML.
	 * @param string $page_url Absolute URL of the page (to resolve relative references).
	 * @return array{resources: array<int, array{directive: string, url: string}>, stylesheets: string[], inline: array<string, int>, meta_policies: string[], truncated: bool, error: string}
	 *         Error is "dom_missing" or "" .
	 */
	public static function parse( $html, $page_url ) {
		$result = array(
			'resources'     => array(),
			'stylesheets'   => array(),
			'inline'        => array(
				'scripts'     => 0,
				'styles'      => 0,
				'handlers'    => 0,
				'style_attrs' => 0,
			),
			'meta_policies' => array(),
			'truncated'     => false,
			'error'         => '',
		);
		if ( ! self::is_available() ) {
			$result['error'] = 'dom_missing';
			return $result;
		}

		$previous = libxml_use_internal_errors( true );
		$dom      = new \DOMDocument();
		// No network access while parsing, no warnings; the encoding hint keeps UTF-8 intact.
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$base  = $page_url;
		$count = 0;
		$add   = static function ( $directive, $reference ) use ( &$result, &$base ) {
			if ( count( $result['resources'] ) >= Page_Parser::MAX_RESOURCES ) {
				$result['truncated'] = true;
				return;
			}
			$url = Page_Parser::resolve( $reference, $base );
			if ( '' !== $url ) {
				$result['resources'][] = array(
					'directive' => $directive,
					'url'       => $url,
				);
			}
		};

		foreach ( $dom->getElementsByTagName( '*' ) as $element ) {
			if ( ++$count > self::MAX_ELEMENTS ) {
				$result['truncated'] = true;
				break;
			}
			$tag = strtolower( $element->nodeName );

			// Inline code and event handlers are counted, never stored.
			if ( $element->hasAttributes() ) {
				foreach ( $element->attributes as $attribute ) {
					$name = strtolower( $attribute->nodeName );
					if ( 'style' === $name ) {
						++$result['inline']['style_attrs'];
					} elseif ( strlen( $name ) > 2 && 0 === strpos( $name, 'on' ) ) {
						++$result['inline']['handlers'];
					}
				}
			}

			switch ( $tag ) {
				case 'base':
					$resolved = self::resolve( $element->getAttribute( 'href' ), $page_url );
					if ( '' !== $resolved ) {
						$base = $resolved;
						$add( 'base-uri', $element->getAttribute( 'href' ) );
					}
					break;

				case 'script':
					if ( $element->hasAttribute( 'src' ) ) {
						$add( 'script-src', $element->getAttribute( 'src' ) );
					} else {
						$type = strtolower( trim( $element->getAttribute( 'type' ) ) );
						if ( '' === $type || 'module' === $type || 1 === preg_match( '#^(text|application)/(x-)?(java|ecma)script$#', $type ) ) {
							++$result['inline']['scripts'];
						}
					}
					break;

				case 'style':
					++$result['inline']['styles'];
					break;

				case 'link':
					$rel  = preg_split( '/\s+/', strtolower( trim( $element->getAttribute( 'rel' ) ) ), -1, PREG_SPLIT_NO_EMPTY );
					$rel  = is_array( $rel ) ? $rel : array();
					$href = $element->getAttribute( 'href' );
					if ( in_array( 'stylesheet', $rel, true ) ) {
						$add( 'style-src', $href );
						$absolute = self::resolve( $href, $base );
						if ( '' !== $absolute ) {
							if ( count( $result['stylesheets'] ) < self::MAX_STYLESHEETS ) {
								$result['stylesheets'][] = $absolute;
							} else {
								$result['truncated'] = true;
							}
						}
					} elseif ( array() !== array_intersect( $rel, array( 'icon', 'apple-touch-icon', 'apple-touch-icon-precomposed', 'mask-icon' ) ) ) {
						$add( 'img-src', $href );
					} elseif ( in_array( 'modulepreload', $rel, true ) ) {
						$add( 'script-src', $href );
					} elseif ( in_array( 'preload', $rel, true ) ) {
						$as  = strtolower( trim( $element->getAttribute( 'as' ) ) );
						$map = array(
							'script' => 'script-src',
							'worker' => 'worker-src',
							'style'  => 'style-src',
							'font'   => 'font-src',
							'image'  => 'img-src',
							'audio'  => 'media-src',
							'video'  => 'media-src',
							'track'  => 'media-src',
						);
						if ( isset( $map[ $as ] ) ) {
							$add( $map[ $as ], $href );
						}
					}
					break;

				case 'img':
					$add( 'img-src', $element->getAttribute( 'src' ) );
					foreach ( self::srcset_urls( $element->getAttribute( 'srcset' ) ) as $candidate ) {
						$add( 'img-src', $candidate );
					}
					break;

				case 'source':
					$parent = $element->parentNode ? strtolower( $element->parentNode->nodeName ) : '';
					if ( 'video' === $parent || 'audio' === $parent ) {
						$add( 'media-src', $element->getAttribute( 'src' ) );
					} else {
						foreach ( self::srcset_urls( $element->getAttribute( 'srcset' ) ) as $candidate ) {
							$add( 'img-src', $candidate );
						}
					}
					break;

				case 'video':
					$add( 'media-src', $element->getAttribute( 'src' ) );
					$add( 'img-src', $element->getAttribute( 'poster' ) );
					break;

				case 'audio':
				case 'track':
					$add( 'media-src', $element->getAttribute( 'src' ) );
					break;

				case 'iframe':
				case 'frame':
					$add( 'frame-src', $element->getAttribute( 'src' ) );
					break;

				case 'embed':
					$add( 'object-src', $element->getAttribute( 'src' ) );
					break;

				case 'object':
					$add( 'object-src', $element->getAttribute( 'data' ) );
					break;

				case 'form':
					$add( 'form-action', $element->getAttribute( 'action' ) );
					break;

				case 'meta':
					if ( 'content-security-policy' === strtolower( trim( $element->getAttribute( 'http-equiv' ) ) ) ) {
						$content = trim( $element->getAttribute( 'content' ) );
						if ( '' !== $content && count( $result['meta_policies'] ) < 5 ) {
							$result['meta_policies'][] = substr( $content, 0, 8000 );
						}
					}
					break;
			}
		}

		$result['stylesheets'] = array_values( array_unique( $result['stylesheets'] ) );
		return $result;
	}
}
