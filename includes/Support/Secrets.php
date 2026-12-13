<?php
/**
 * Keeps secrets (courier keys) unreadable in the database.
 *
 * A saved value looks like `stcp1:` plus base64 of a random nonce and the encrypted text (libsodium secretbox, or
 * AES-256-GCM through OpenSSL where libsodium is missing). The key is made from the site's own WordPress salts, so a
 * copy of the database alone (a backup, a leaked dump, a support export) does not give the keys away. It does not
 * protect against someone who can run code on the site, because that code can ask for the key too. If the salts in
 * wp-config.php change, a saved secret cannot be read any more and reads as empty: the owner connects the courier
 * again. A value that was never encrypted (saved by an older version) is read as it is.
 *
 * @package StoreCockpit
 */

namespace StoreCockpit\Support;

defined( 'ABSPATH' ) || exit;

final class Secrets {

	const PREFIX_SODIUM  = 'stcp1:';
	const PREFIX_OPENSSL = 'stcp2:';

	public static function is_encrypted( string $value ): bool {
		return 0 === strpos( $value, self::PREFIX_SODIUM ) || 0 === strpos( $value, self::PREFIX_OPENSSL );
	}

	/**
	 * Encrypt a text. Empty text stays empty; where no encryption is possible here the text is returned as it is.
	 */
	public static function encrypt( string $plain ): string {
		if ( '' === $plain || self::is_encrypted( $plain ) ) {
			return $plain;
		}

		try {
			if ( function_exists( 'sodium_crypto_secretbox' ) ) {
				$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

				return self::PREFIX_SODIUM . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary to text, not obfuscation.
			}

			if ( function_exists( 'openssl_encrypt' ) && in_array( 'aes-256-gcm', openssl_get_cipher_methods(), true ) ) {
				$nonce = random_bytes( 12 );
				$tag   = '';
				$text  = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $nonce, $tag );

				if ( false !== $text && 16 === strlen( $tag ) ) {
					return self::PREFIX_OPENSSL . base64_encode( $nonce . $tag . $text ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary to text, not obfuscation.
				}
			}
		} catch ( \Throwable $e ) {
			return $plain;
		}

		return $plain;
	}

	/**
	 * The text behind a saved value. A value that is not encrypted comes back as it is; one that cannot be opened
	 * (changed salts, damaged text) comes back empty.
	 */
	public static function decrypt( string $saved ): string {
		if ( ! self::is_encrypted( $saved ) ) {
			return $saved;
		}

		$raw = base64_decode( substr( $saved, 6 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Text form of binary data.

		if ( false === $raw ) {
			return '';
		}

		try {
			if ( 0 === strpos( $saved, self::PREFIX_SODIUM ) && function_exists( 'sodium_crypto_secretbox_open' ) ) {
				if ( strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
					return '';
				}

				$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );

				return false === $plain ? '' : $plain;
			}

			if ( 0 === strpos( $saved, self::PREFIX_OPENSSL ) && function_exists( 'openssl_decrypt' ) && strlen( $raw ) > 28 ) {
				$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );

				return false === $plain ? '' : $plain;
			}
		} catch ( \Throwable $e ) {
			return '';
		}

		return '';
	}

	/**
	 * 32 bytes made from the site's salts.
	 */
	private static function key(): string {
		return hash( 'sha256', 'stcp-secrets|' . wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ), true );
	}
}
