<?php

declare(strict_types=1);

namespace Parisek\LintKit\WordPress\PHPStan;

use PHPStan\Analyser\ResultCache\ResultCacheMetaExtension;

/**
 * Makes the PHPStan result cache depend on the post type JSON files.
 *
 * ArticlePostTypesConsistencyRule reads `templates/<cpt>/<cpt>.json`. PHPStan tracks only PHP files,
 * so without this class a change of `supports` keeps the old result.
 *
 * PHPStan 2.4 deprecates this interface in favor of file tracking. The package supports PHPStan from
 * 2.2, and this interface works in the whole range.
 */
final class PostTypeJsonCacheMeta implements ResultCacheMetaExtension
{
	public function __construct(private readonly string $themePath)
	{
	}

	public function getKey(): string
	{
		return 'portadesign.wp.postTypeJson';
	}

	public function getHash(): string
	{
		$hashes = [];
		foreach (glob(rtrim($this->themePath, '/') . '/templates/*/*.json') ?: [] as $file) {
			$hashes[basename(dirname($file)) . '/' . basename($file)] = hash_file('sha256', $file);
		}

		return hash('sha256', (string) json_encode($hashes));
	}
}
