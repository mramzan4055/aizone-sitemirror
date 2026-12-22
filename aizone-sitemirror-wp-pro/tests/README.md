# Tests

Not part of the plugin that customers install. Copy this folder into the plugin folder of a **test website**. The tests create and delete pages, products and users.

- `php tests/php/run.php /path/to/wordpress` runs the server tests. They need no other tool. With WooCommerce active, the shop tests run too.
- `php tests/tools/make-pot.php` rebuilds the list of texts for translators. Run it after changing a text.
- `php tests/tools/pseudo-mo.php ur /path/to/wordpress/wp-content/languages/plugins` makes a pretend translation. Texts that still show without ‹ › cannot be translated.
