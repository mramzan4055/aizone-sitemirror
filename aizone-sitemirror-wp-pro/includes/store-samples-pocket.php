<?php
/** Sample products of the pocket store. Names and prices are invented; the pictures were modelled for this plugin. */
defined( 'ABSPATH' ) || exit;

return array(
    'categories' => array(
        'phones' => array( 'Phones', 'm-aura-blue', 'Clear screens, honest batteries and cameras that are quick to open.' ),
        'tablets' => array( 'Tablets', 'm-tab-x', 'More room to read, draw and plan.' ),
        'wearables' => array( 'Watches and earbuds', 'm-watch-blue', 'Small things that save you from taking out the phone.' ),
        'phone-extras' => array( 'Accessories', 'm-case-coral', 'Cases, chargers and power for the day.' ),
    ),
    'products' => array(
        array( 'm-aura-blue', 'Lumo 8 Aura', 'phones', 84999, 77999, 'Blue' ),
        array( 'm-edge-black', 'Lumo 8 Line', 'phones', 109999, 0, 'Black' ),
        array( 'm-max-violet', 'Lumo 8 Grand', 'phones', 154999, 142999, 'Violet' ),
        array( 'm-core-green', 'Lumo Core', 'phones', 49999, 0, 'Green' ),
        array( 'm-lite-coral', 'Lumo Mini', 'phones', 32999, 28999, 'Coral' ),
        array( 'm-tab-x', 'Lumo Board 11 with pen', 'tablets', 89999, 0, 'Grey' ),
        array( 'm-buds-white', 'Lumo Drops earbuds', 'wearables', 12999, 9999, 'White' ),
        array( 'm-watch-black', 'Lumo Beat watch', 'wearables', 24999, 0, 'Black' ),
        array( 'm-case-coral', 'Soft case for Lumo 8', 'phone-extras', 1999, 1499, 'Coral' ),
        array( 'm-bank-black', 'Power bank, 10,000 mAh', 'phone-extras', 6999, 0, 'Black' ),
        array( 'm-plug-x', 'Two-port charger with cable', 'phone-extras', 4999, 3999, 'White' ),
        array( 'm-pad-x', 'Wireless charging pad', 'phone-extras', 5999, 0, 'Black' ),
    ),
    'choices' => array(
        'm-aura-blue' => array( 'memory' => array( '8 GB + 128 GB' => 0, '8 GB + 256 GB' => 8000, '12 GB + 512 GB' => 21000 ), 'colour' => array( 'Blue' => 'm-aura-blue', 'Sand' => 'm-aura-sand', 'Black' => 'm-aura-black' ) ),
        'm-edge-black' => array( 'memory' => array( '8 GB + 256 GB' => 0, '12 GB + 512 GB' => 18000 ), 'colour' => array( 'Black' => 'm-edge-black', 'Mint' => 'm-edge-mint', 'Rose' => 'm-edge-rose' ) ),
        'm-max-violet' => array( 'memory' => array( '12 GB + 256 GB' => 0, '16 GB + 1 TB' => 45000 ), 'colour' => array( 'Violet' => 'm-max-violet', 'White' => 'm-max-white' ) ),
        'm-core-green' => array( 'memory' => array( '6 GB + 128 GB' => 0, '8 GB + 256 GB' => 9000 ), 'colour' => array( 'Green' => 'm-core-green', 'Blue' => 'm-core-blue' ) ),
        'm-lite-coral' => array( 'memory' => array( '4 GB + 64 GB' => 0, '6 GB + 128 GB' => 5000 ), 'colour' => array( 'Coral' => 'm-lite-coral', 'White' => 'm-lite-white' ) ),
        'm-buds-white' => array( 'colour' => array( 'White' => 'm-buds-white', 'Blue' => 'm-buds-blue' ) ),
        'm-watch-black' => array( 'colour' => array( 'Black' => 'm-watch-black', 'Blue' => 'm-watch-blue' ) ),
        'm-case-coral' => array( 'colour' => array( 'Coral' => 'm-case-coral', 'Navy' => 'm-case-navy', 'Sage' => 'm-case-sage' ) ),
        'm-bank-black' => array( 'colour' => array( 'Black' => 'm-bank-black', 'White' => 'm-bank-white' ) ),
    ),
    'gallery' => array(
        'm-aura-blue' => array( 'm-aura-blue-near' ),
        'm-edge-black' => array( 'm-edge-black-near' ),
        'm-max-violet' => array( 'm-max-violet-near' ),
        'm-buds-white' => array( 'm-buds-white-near' ),
        'm-watch-black' => array( 'm-watch-black-near', 'm-watch-black-side' ),
    ),
    'together' => array(
        'm-aura-blue' => array( 'm-plug-x', 'm-pad-x' ),
        'm-edge-black' => array( 'm-plug-x', 'm-pad-x' ),
        'm-max-violet' => array( 'm-pad-x', 'm-plug-x' ),
        'm-core-green' => array( 'm-plug-x' ),
        'm-lite-coral' => array( 'm-plug-x' ),
        'm-tab-x' => array( 'm-plug-x' ),
    ),
    'details' => array(
        'phones' => array( "Bright screen, easy to read outside\nCamera opens with two presses\nCharges to half while you have breakfast", '', array( 'A screen that is easy on the eyes', 'Bright enough for a sunny street and soft enough for the evening. Text stays sharp and scrolling feels smooth.', 'Photos that come out right', 'Point and press. The camera sorts out the light, so you can look at the moment instead of the settings.', 'A battery for the whole day', 'Maps, music, calls and messages, and still something left in the evening.' ) ),
        'tablets' => array( "Pen included\nSits flat on a table\nTwo windows side by side", "Screen\nSize: 11 inch\nRefresh rate: 120 Hz\nBattery\nCapacity: 8000 mAh\nIn the box\nContents: Tablet, pen, cable", array( 'A page that never ends', 'Write, draw and mark documents by hand.', 'Easy to share', 'Prop it up for a film, pass it around for photos.' ) ),
        'wearables' => array( "Light enough to forget\nPairs once, then by itself\nSeveral days between charges", "Battery\nLasts: Several days\nCharging: Magnetic\nMore\nWater: Splash proof", array( 'Less phone, more day', 'See who is calling and leave the rest for later.', 'Comfortable for hours', 'Rounded edges and soft materials where it touches you.' ) ),
        'phone-extras' => array( "Fits in every bag\nMade for daily use", "More\nCable: USB-C\nIn the box\nContents: Product, short guide", array( 'Small helpers', 'The things you miss only when you leave them at home.', 'Made to be used', 'Rounded corners, solid plugs, no loose parts.' ) ),
    ),
    'specs' => array(
        'm-aura-blue' => "Screen\nSize: 6.6 inch\nType: AMOLED\nRefresh rate: 120 Hz\nCamera\nMain camera: 50 megapixel, three lenses\nFront camera: 32 megapixel\nBattery\nCapacity: 5000 mAh\nCharging: 67 W\nMore\nWater: IP68",
        'm-edge-black' => "Screen\nSize: 6.4 inch\nType: AMOLED\nRefresh rate: 120 Hz\nCamera\nMain camera: 50 megapixel, three lenses\nFront camera: 32 megapixel\nBattery\nCapacity: 4700 mAh\nCharging: 67 W\nMore\nWater: IP68",
        'm-max-violet' => "Screen\nSize: 6.9 inch\nType: AMOLED\nRefresh rate: 144 Hz\nCamera\nMain camera: 200 megapixel, two lenses\nFront camera: 32 megapixel\nBattery\nCapacity: 5500 mAh\nCharging: 100 W\nMore\nWater: IP68",
        'm-core-green' => "Screen\nSize: 6.5 inch\nType: AMOLED\nRefresh rate: 90 Hz\nCamera\nMain camera: 50 megapixel, two lenses\nFront camera: 16 megapixel\nBattery\nCapacity: 5000 mAh\nCharging: 33 W\nMore\nWater: IP54",
        'm-lite-coral' => "Screen\nSize: 6.1 inch\nType: LCD\nRefresh rate: 90 Hz\nCamera\nMain camera: 48 megapixel, two lenses\nFront camera: 8 megapixel\nBattery\nCapacity: 4500 mAh\nCharging: 18 W\nMore\nWater: IP52",
    ),
);
