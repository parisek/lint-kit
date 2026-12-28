<?php

declare(strict_types=1);

// Expected: 2 errors (portadesign.wp.articlePostTypesConsistency)

// Fixture for ArticlePostTypesConsistencyRule. The rule runs only in a file named Base.php and reads
// ../templates/<cpt>/<cpt>.json. `reference` and `branch` support the editor. `note` does not, and
// `topic` is a taxonomy. The config exempts `branch`.

namespace ExampleSite;

class BaseMissing
{
	/** @var list<string> */
	private array $article_post_types;

	public function __construct()
	{
		// === FAIL: `reference` supports the editor and is not listed ===
		$this->article_post_types = ['post'];
	}
}

class BaseContradiction
{
	/** @var list<string> */
	private array $article_post_types;

	public function __construct()
	{
		// === FAIL: `branch` is listed and exempt ===
		$this->article_post_types = ['post', 'reference', 'branch'];
	}
}

class BaseComplete
{
	/** @var list<string> */
	private array $article_post_types;

	/** @var list<string> */
	private array $other;

	public function __construct()
	{
		// === OK: every editor post type is listed or exempt ===
		$this->article_post_types = ['post', 'reference'];

		// === OK: another property ===
		$this->other = ['post'];
	}
}
