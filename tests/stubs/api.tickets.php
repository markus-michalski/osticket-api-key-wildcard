<?php
class TicketApiController extends ApiController
{
    function create($format)
    {
        // Like osTicket: the key is required before anything is created
        $key = $this->requireApiKey();
        if (!is_object($key) || !$key->canCreateTickets()) {
            return $this->exerr(401, __('API key not authorized'));
        }

        return "created $format";
    }
}
