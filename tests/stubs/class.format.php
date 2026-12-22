<?php
class Format
{
    static function htmlchars($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }

    // Like osTicket: tags are only stripped on request
    static function sanitize($text, $striptags = false)
    {
        return $striptags ? strip_tags((string) $text) : (string) $text;
    }
}
