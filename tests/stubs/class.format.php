<?php
class Format
{
    static function htmlchars($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }

    static function sanitize($text)
    {
        return strip_tags((string) $text);
    }
}
