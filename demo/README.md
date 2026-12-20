# PHP HTML Diff — Demos & Examples

## Interactive Browser Playground

Start PHP's built-in development server from the repository root:

```bash
php -S localhost:8080 -t demo
```

Then open [http://localhost:8080](http://localhost:8080) in your browser to test presets or paste your own HTML snippets.

## CLI Examples

Run the CLI example gallery from the repository root:

```bash
php demo/examples.php
```

## Static Site (GitHub Pages)

Render every preset to plain HTML pages (the showcase becomes `index.html`):

```bash
php demo/build-static.php /path/to/output
```

The `gh-pages` branch is this output, published at <https://rashid2538.github.io/php-htmldiff/>. Re-run it after a release and commit the result to `gh-pages`.
