<?php
namespace Actinity\ActiniteClient\Services;

use Actinity\ActiniteClient\Node;

class BorkService
{
    public static function bork(array $fieldDefinition, $content)
    {
        if(!($fieldDefinition['localise'] ?? false)) {
            return $content;
        }
        if($fieldDefinition['type'] === 'text' || $fieldDefinition['type'] === 'html') {
            return static::borkText($content);
        }
        return $content;
    }

    private static function borkText($content)
    {
        // Split the content by placeholders and HTML tags, capturing them as separate segments
        $segments = preg_split('/(\{.*?\}|<[^>]+>)/', $content, -1, PREG_SPLIT_DELIM_CAPTURE);

        $result = array();

        foreach ($segments as $segment) {
            // Check if the segment is a placeholder or an HTML tag
            if (preg_match('/^\{.*\}$/', $segment) || preg_match('/^<[^>]+>$/', $segment)) {
                $result[] = $segment; // Keep the placeholder or HTML tag as is
            } else {
                // Remove punctuation from the segment
                $cleanSegment = preg_replace('/[?()\[\]:;.,]/', '', $segment);

                // Calculate the number of "borks" based on the cleaned segment length
                $numborks = max(floor(strlen($cleanSegment) / 5), 1);
                $borks = array_fill(0, $numborks, "bork");

                // Replace the original segment with "borks" while preserving the original punctuation
                $result[] = static::replaceWithBorks($segment, $borks);
            }
        }

        // Join all parts back together
        return implode(" ", $result);
    }

    private static function replaceWithBorks($originalSegment, $borks)
    {
        $result = '';
        $borkIndex = 0;
        $isWord = false;

        for ($i = 0; $i < strlen($originalSegment); $i++) {
            $char = $originalSegment[$i];
            if (preg_match('/[a-zA-Z0-9]/', $char)) {
                if (!$isWord && isset($borks[$borkIndex])) {
                    $result .= $borks[$borkIndex++];
                    $isWord = true;
                }
            } else {
                $result .= $char;
                $isWord = false;
            }
        }

        return $result;
    }
}