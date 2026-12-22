<?php
class ApiController
{
    function requireApiKey()
    {
        return 'core key check';
    }

    function exerr($code, $message)
    {
        return $code;
    }
}

function __($text)
{
    return $text;
}
