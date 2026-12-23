<?php

declare(strict_types=1);

namespace AcMarche\Hrm\Services;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Converts legacy plain-text values (former textareas displayed with nl2br())
 * into HTML for RichEditor columns, while leaving values that already contain
 * HTML untouched so they are never double-encoded.
 */
final class LegacyRichTextNormalizer
{
    /**
     * Elements TipTap parses as blocks; anything else is inline content. A
     * `div` counts as a block only until replaceDivisions() removes it.
     *
     * @var array<int, string>
     */
    private const array BLOCK_ELEMENTS = [
        'p', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'blockquote', 'div', 'pre', 'table', 'figure', 'hr',
    ];

    /**
     * @return string|null The HTML representation, or the original value when it
     *                     is already HTML, empty, or null.
     */
    public function normalize(?string $value): ?string
    {
        if ($value === null || mb_trim($value) === '') {
            return $value;
        }

        if ($this->looksLikeHtml($value)) {
            return $value;
        }

        return $this->toHtml($value);
    }

    /**
     * Prepare a stored value for a RichEditor field.
     *
     * TipTap only accepts block nodes at the root of the document and inside
     * blockquotes and list items. Inline content found there (legacy bare
     * HTML such as `Ligne 1<br>Ligne 2`, or text pasted next to a blockquote
     * from an email) produces an invalid document: the user can then neither
     * create a new line nor paste. Each such run of inline content is
     * therefore wrapped in a paragraph.
     *
     * @return string|null The HTML ready for the editor, or the original value
     *                     when it is empty or null.
     */
    public function normalizeForEditor(?string $value): ?string
    {
        $normalized = $this->normalize($value);

        if ($normalized === null || mb_trim($normalized) === '') {
            return $normalized;
        }

        return $this->wrapStrayInlineContent($normalized);
    }

    /**
     * Detect content already produced by the RichEditor (real HTML tags).
     */
    public function looksLikeHtml(string $value): bool
    {
        return (bool) preg_match(
            '/<\/?(p|br|ul|ol|li|strong|em|b|i|u|a|h[1-6]|blockquote|div|span|table|tr|td|th|img|pre|code)\b[^>]*>/i',
            $value,
        );
    }

    /**
     * Wrap every run of inline nodes sitting directly in the document root, a
     * blockquote or a list item in a paragraph. The value is returned as is
     * when nothing needs wrapping, so valid content is never re-serialized.
     */
    private function wrapStrayInlineContent(string $html): string
    {
        $document = HTMLDocument::createFromString(
            '<!DOCTYPE html><html><body>'.$html.'</body></html>',
            LIBXML_NOERROR,
            'UTF-8',
        );

        $body = $document->body;

        if ($body === null) {
            return $html;
        }

        $hasWrapped = $this->replaceDivisions($body);
        $hasWrapped = $this->wrapInlineRunsOf($body) || $hasWrapped;

        foreach ($body->querySelectorAll('blockquote, li') as $container) {
            $hasWrapped = $this->wrapInlineRunsOf($container) || $hasWrapped;
        }

        return $hasWrapped ? $body->innerHTML : $html;
    }

    /**
     * TipTap has no node for `<div>` (pasted email quotes and signatures):
     * its text would end up inline. A div holding only inline content becomes
     * a paragraph; one holding blocks is unwrapped. Innermost divs go first.
     *
     * @return bool Whether at least one div was replaced.
     */
    private function replaceDivisions(Element $body): bool
    {
        $divisions = array_reverse(iterator_to_array($body->querySelectorAll('div')));

        foreach ($divisions as $division) {
            if ($this->containsBlockElement($division)) {
                $division->replaceWith(...iterator_to_array($division->childNodes));

                continue;
            }

            $paragraph = $body->ownerDocument->createElement('p');
            $paragraph->append(...iterator_to_array($division->childNodes));
            $division->replaceWith($paragraph);
        }

        return $divisions !== [];
    }

    private function containsBlockElement(Element $element): bool
    {
        foreach ($element->children as $child) {
            if ($this->isBlockElement($child)) {
                return true;
            }
        }

        return false;
    }

    private function isBlockElement(Node $node): bool
    {
        return $node instanceof Element
            && in_array(mb_strtolower($node->localName), self::BLOCK_ELEMENTS, true);
    }

    /**
     * @return bool Whether at least one run of inline nodes was wrapped.
     */
    private function wrapInlineRunsOf(Element $container): bool
    {
        /** @var array<int, array<int, Node>> $runs */
        $runs = [];
        $currentRun = [];

        foreach (iterator_to_array($container->childNodes) as $child) {
            if ($this->isBlockElement($child)) {
                $runs[] = $currentRun;
                $currentRun = [];

                continue;
            }

            $currentRun[] = $child;
        }

        $runs[] = $currentRun;
        $hasWrapped = false;

        foreach ($runs as $run) {
            if (! $this->hasVisibleContent($run)) {
                continue;
            }

            $paragraph = $container->ownerDocument->createElement('p');
            $run[0]->before($paragraph);
            $paragraph->append(...$run);
            $hasWrapped = true;
        }

        return $hasWrapped;
    }

    /**
     * A run made only of whitespace (or comments) between two blocks is
     * formatting, not content, and is left alone. A non-breaking space is
     * content: TipTap keeps it as a text node.
     *
     * @param  array<int, Node>  $run
     */
    private function hasVisibleContent(array $run): bool
    {
        foreach ($run as $node) {
            if ($node instanceof Element) {
                return true;
            }

            if ($node instanceof Text && mb_trim($node->textContent, " \t\n\r\f") !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Mirror the old display logic (escape, then convert newlines to <br>)
     * so migrated content renders exactly as it did before.
     */
    private function toHtml(string $value): string
    {
        return '<p>'.nl2br(e(mb_trim($value))).'</p>';
    }
}
