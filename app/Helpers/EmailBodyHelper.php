<?php

declare(strict_types=1);

namespace App\Helpers;

use Illuminate\Support\Facades\Log;

class EmailBodyHelper
{
    public static function extractBodyPart($body): array
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $boundaryMatch = [];
        if (preg_match('/Content-Type:.*?boundary=["\']?([^\s"\']+)["\']?/is', $body, $boundaryMatch)) {
            $boundary = $boundaryMatch[1];
            $parts = preg_split('/--' . preg_quote($boundary, '/') . '(?!--)/', $body, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($parts as $part) {
                $htmlMatch = [];
                if (preg_match('/Content-Type: text\/html.*?charset=[\'\"]?([^\s\'\"]+)[\'\"]?([\s\S]*)/is', $part, $htmlMatch)) {
                    $content = trim($htmlMatch[2]);
                    if (stripos($part, 'Content-Transfer-Encoding: base64') !== false) {
                        $content = base64_decode($content);
                    } elseif (stripos($part, 'Content-Transfer-Encoding: quoted-printable') !== false) {
                        $content = quoted_printable_decode($content);
                    }
                    $content = mb_convert_encoding($content, 'HTML-ENTITIES', $htmlMatch[1] ?: 'UTF-8');
                    if (!preg_match('/<html\b/i', $content)) {
                        $content = '<html><body>' . $content . '</body></html>';
                    }
                    Log::info("Extracted HTML part (first 1000 chars): " . substr($content, 0, 1000));
                    return ['isHtml' => true, 'content' => $content];
                }
                $textMatch = [];
                if (preg_match('/Content-Type: text\/plain.*?charset=[\'\"]?([^\s\'\"]+)[\'\"]?([\s\S]*)/is', $part, $textMatch)) {
                    $content = trim($textMatch[2]);
                    if (stripos($part, 'Content-Transfer-Encoding: base64') !== false) {
                        $content = base64_decode($content);
                    } elseif (stripos($part, 'Content-Transfer-Encoding: quoted-printable') !== false) {
                        $content = quoted_printable_decode($content);
                    }
                    $content = mb_convert_encoding($content, 'UTF-8', $textMatch[1] ?: 'UTF-8');
                    Log::info("Extracted plain text part (first 1000 chars): " . substr($content, 0, 1000));
                    return ['isHtml' => false, 'content' => $content];
                }
            }
        }
        $isHtml = preg_match('/<html\b|<body\b|<td\b/i', $body) > 0;
        $content = mb_convert_encoding($body, $isHtml ? 'HTML-ENTITIES' : 'UTF-8', mb_detect_encoding($body) ?: 'UTF-8');
        if ($isHtml && !preg_match('/<html\b/i', $content)) {
            $content = '<html><body>' . $content . '</body></html>';
        }
        Log::info("Using raw body as " . ($isHtml ? 'HTML' : 'text') . " (first 1000 chars): " . substr($content, 0, 1000));
        return ['isHtml' => $isHtml, 'content' => $content];
    }
}
