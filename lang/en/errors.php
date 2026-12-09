<?php

return [
    '403' => [
        'title' => 'Forbidden',
        'message' => 'You do not have permission to access this page.',
    ],
    '404' => [
        'title' => 'Page not found',
        'message' => 'The page you are looking for does not exist or was moved.',
    ],
    '419' => [
        'title' => 'Page expired',
        'message' => 'Your session has expired. Please reload the page and try again.',
    ],
    '500' => [
        'title' => 'Something went wrong',
        'message' => 'An unexpected error occurred. Please try again later.',
        'reference' => 'Support reference: :id',
    ],
];
