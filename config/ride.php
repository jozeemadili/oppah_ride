<?php

/** Oppah Ride business settings. */
return [
    'otp' => [
        'length' => 6,
        'ttl_minutes' => 5,
        'max_attempts' => 5,         // wrong codes before the code is burnt
        'resend_after_seconds' => 60,
        'max_per_hour' => 5,         // codes per phone per hour
        // Testing without paid SMS: when set (e.g. 123456) every phone gets this code and no SMS is sent.
        // Leave empty in real production.
        'test_code' => env('OTP_TEST_CODE'),
    ],

    // Place search, addresses and driving routes.
    //   osm:    Nominatim + OSRM (free; the public servers are for testing only, run your own or pay a host in production)
    //   google: Places + Geocoding + Directions (needs GOOGLE_MAPS_KEY with those APIs enabled and billing on)
    'maps' => [
        'driver' => env('MAPS_DRIVER', 'osm'),
        'google_key' => env('GOOGLE_MAPS_KEY'),
        'nominatim_url' => env('NOMINATIM_URL', 'https://nominatim.openstreetmap.org'),
        'osrm_url' => env('OSRM_URL', 'https://router.project-osrm.org'),
        'user_agent' => 'OppahRide/1.0 (+https://oppahride.co.tz)',
        'country' => 'tz',
        'language' => 'sw,en',
    ],

    // Where the apps open their WebSocket (Reverb). Null host: the API's own host.
    'realtime' => [
        'host' => env('REVERB_PUBLIC_HOST'),
        'port' => (int) env('REVERB_PUBLIC_PORT', 8080),
        'scheme' => env('REVERB_PUBLIC_SCHEME', 'http'),
    ],

    'dispatch' => [
        'offer_seconds' => 15,          // a driver has this long to accept
        'search_radius_km' => [3, 5, 8], // widened while nobody accepts
        'give_up_after_seconds' => 120,  // then: no driver found
        'location_fresh_seconds' => 60,  // an online driver silent longer than this is not offered trips
        'max_offers' => 10,
    ],

    // Cash only for now: drivers keep the fare and owe Oppah the commission.
    'finance' => [
        'debt_limit' => (int) env('DRIVER_DEBT_LIMIT', 30000),   // TZS: no more trips at or past this debt
        'warn_at' => (int) env('DRIVER_DEBT_WARN', 20000),       // TZS: the app warns from here
        // Shown in the driver app under "How to pay". {ref} becomes the driver's phone number.
        'pay_instructions' => [
            'sw' => env('DRIVER_PAY_SW', 'Lipa ofisini kwa Oppah Ride, au kwa simu kwenye namba ya kampuni. Kumbukumbu: {ref}. Finance wataingiza malipo yako.'),
            'en' => env('DRIVER_PAY_EN', 'Pay at the Oppah Ride office, or by mobile money to the company number. Reference: {ref}. Finance will record your payment.'),
        ],
    ],

    'fares' => [
        'round_to' => 100, // TZS: prices are rounded up to this
    ],

    // How SMS go out: "africastalking" in production, "log" locally (the code is written to storage/logs).
    'sms_driver' => env('SMS_DRIVER', 'log'),

    // Documents a driver must upload before the application can be sent for review.
    'driver_documents' => [
        'photo' => ['required' => true, 'en' => 'Profile photo', 'sw' => 'Picha yako'],
        'licence' => ['required' => true, 'en' => 'Driving licence', 'sw' => 'Leseni ya udereva'],
        'nida' => ['required' => true, 'en' => 'NIDA ID', 'sw' => 'Kitambulisho cha NIDA'],
        'vehicle_registration' => ['required' => true, 'en' => 'Vehicle registration card', 'sw' => 'Kadi ya usajili wa chombo'],
        'insurance' => ['required' => true, 'en' => 'Insurance sticker', 'sw' => 'Bima ya chombo'],
        'latra' => ['required' => false, 'en' => 'LATRA licence', 'sw' => 'Leseni ya LATRA'],
    ],
];
