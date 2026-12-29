<?php

declare(strict_types=1);

namespace Igniter\Orange\Support;

/**
 * Prints plain text typed by staff, such as a menu item description, as safe HTML.
 */
class FormattedText
{
    /**
     * Escapes the text, then puts back the basic formatting tags without their attributes.
     * Line breaks are kept and tags left open are closed, so they can't affect the rest of the page.
     */
    public static function toHtml(?string $text): string
    {
        $openTags = [];

        $html = (string)preg_replace_callback(
            '/&lt;(\/?)(b|strong|i|em|u|br)(?=\s|\/|&gt;)(?:(?!&lt;|&gt;).)*&gt;/is',
            function(array $matches) use (&$openTags): string {
                $tag = strtolower($matches[2]);
                if ($tag === 'br') {
                    return '<br>';
                }

                if ($matches[1] === '') {
                    $openTags[] = $tag;

                    return '<'.$tag.'>';
                }

                if (!in_array($tag, $openTags, true)) {
                    return '';
                }

                $closed = '';
                do {
                    $lastTag = array_pop($openTags);
                    $closed .= '</'.$lastTag.'>';
                } while ($lastTag !== $tag);

                return $closed;
            },
            e($text, false),
        );

        foreach (array_reverse($openTags) as $tag) {
            $html .= '</'.$tag.'>';
        }

        return nl2br($html);
    }
}
