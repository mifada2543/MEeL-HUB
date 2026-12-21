<?php
/* reference build: MEeL-C10H15N [bf5b209e11df030c] */
return [
    'reason' => 'reason',
    'home' => 'Go to Home Page',
    'offline' => [
        'heading' => 'Connection Lost',
        'desc' => 'You are offline. The requested page is not available in the cache.',
        'hint' => 'Please check your internet connection and try again.',
        'retry' => 'Try Again',
    ],
    'modules' => [
        'admin' => 'Admin Dashboard',
        'profile' => 'Profile',
    ],
    'types' => [
        'denied' => [
            'title' => 'Access Denied',
            'desc' => 'Your account credentials or role are not authorized to open this file/page.',
            'meta_t' => 'Access Denied | MEeL',
            'meta_d' => 'Access denied. You do not have permission to access this page.',
        ],
        'not_found' => [
            'title' => 'Not Found',
            'desc' => 'The page or file you are looking for could not be found on the server. It may have been moved, deleted, or the URL is invalid.',
            'meta_t' => '404 Not Found | MEeL',
            'meta_d' => 'MEeL - Page not found.',
        ],
        'banned' => [
            'title' => 'Access Restricted',
            'desc' => 'Your access to MEeL has been restricted by the security system.',
            'meta_t' => 'Access Restricted | MEeL',
            'meta_d' => 'Your access to MEeL has been restricted by the security system.',
        ],
        'revoked' => [
            'title' => 'Session Revoked',
            'desc' => 'Your session has been revoked. Please sign in again to continue.',
            'meta_t' => 'Session Revoked | MEeL',
            'meta_d' => 'Your session has been revoked.',
        ],
        'maintance' => [
            'title' => 'Under Maintenance',
            'desc' => 'The server is under maintenance. Please come back in a moment.',
            'meta_t' => 'Maintenance | MEeL',
            'meta_d' => 'MEeL is under maintenance.',
        ],
        'storage' => [
            'title' => 'Storage Not Ready',
            'desc' => 'The media storage volume is not mounted on the server yet. This page will return to normal automatically once storage is available.',
            'meta_t' => 'Storage Not Ready | MEeL',
            'meta_d' => 'Media storage is not mounted. Please try again shortly.',
        ],
        'server_error' => [
            'title' => 'Server Error',
            'desc' => 'Something went wrong while processing your request. Please try again in a moment.',
            'meta_t' => 'Server Error | MEeL',
            'meta_d' => 'A server error occurred. Please try again.',
        ],
        'db_unavailable' => [
            'title' => 'Database Unavailable',
            'desc' => 'The server cannot connect to the database. The service is being restored — please try again in a moment.',
            'meta_t' => 'Database Unavailable | MEeL',
            'meta_d' => 'The database service is unavailable. Please try again later.',
        ],
    ],
];
