<?php
/** Sample products of the solo store. Names and prices are invented; the pictures were modelled for this plugin. */
defined( 'ABSPATH' ) || exit;

return array(
    'categories' => array(
        'headphones' => array( 'Headphones', 'o-cans-plum', 'Sound close to you, and nothing else.' ),
        'speakers' => array( 'Speakers', 'o-tube-coral', 'For rooms, balconies and long evenings.' ),
        'daily-tech' => array( 'Daily tech', 'o-watch-ink', 'Small companions in the same colours.' ),
    ),
    'products' => array(
        array( 'o-cans-plum', 'Hollow One headphones', 'headphones', 38999, 0, 'Plum' ),
        array( 'o-buds-plum', 'Hollow Drop earbuds', 'headphones', 18999, 15999, 'Plum' ),
        array( 'o-tube-coral', 'Roam speaker', 'speakers', 21999, 0, 'Coral' ),
        array( 'o-home-plum', 'Hearth home speaker', 'speakers', 32999, 27999, 'Plum' ),
        array( 'o-watch-ink', 'Turn watch', 'daily-tech', 28999, 0, 'Black' ),
        array( 'o-neck-ink', 'Hollow Loop neckband', 'headphones', 8999, 0, 'Black' ),
        array( 'o-shelf-x', 'Pair shelf speakers', 'speakers', 74999, 0, 'Black' ),
        array( 'o-bank-x', 'Carry power bank', 'daily-tech', 7999, 0, 'Plum' ),
    ),
    'choices' => array(
        'o-cans-plum' => array( 'colour' => array( 'Plum' => 'o-cans-plum', 'Sand' => 'o-cans-sand', 'Black' => 'o-cans-ink' ) ),
        'o-buds-plum' => array( 'colour' => array( 'Plum' => 'o-buds-plum', 'Sand' => 'o-buds-sand', 'Black' => 'o-buds-ink' ) ),
        'o-tube-coral' => array( 'colour' => array( 'Coral' => 'o-tube-coral', 'Black' => 'o-tube-ink', 'Olive' => 'o-tube-olive' ) ),
        'o-home-plum' => array( 'colour' => array( 'Plum' => 'o-home-plum', 'Sand' => 'o-home-sand' ) ),
        'o-watch-ink' => array( 'colour' => array( 'Black' => 'o-watch-ink', 'Plum' => 'o-watch-plum', 'Sand' => 'o-watch-sand' ) ),
        'o-neck-ink' => array( 'colour' => array( 'Black' => 'o-neck-ink', 'Plum' => 'o-neck-plum' ) ),
    ),
    'gallery' => array(
        'o-cans-plum' => array( 'o-cans-plum-side', 'o-cans-plum-front', 'o-cans-plum-near' ),
        'o-buds-plum' => array( 'o-buds-plum-near' ),
        'o-tube-coral' => array( 'o-tube-coral-side', 'o-tube-coral-near' ),
        'o-home-plum' => array( 'o-home-plum-top' ),
        'o-watch-ink' => array( 'o-watch-ink-near' ),
        'o-shelf-x' => array( 'o-shelf-x-near' ),
    ),
    'together' => array(
        'o-cans-plum' => array( 'o-bank-x' ),
        'o-tube-coral' => array( 'o-bank-x' ),
        'o-shelf-x' => array( 'o-bank-x' ),
    ),
    'details' => array(
        'headphones' => array( "Quiet on trains and planes\nSoft enough for a whole film\nFolds into its case", "Sound\nDriver: 40 mm\nNoise cancelling: Yes\nBattery\nLasts: Up to 40 hours\nCharging: USB-C\nIn the box\nContents: Headphones, case, cable", array( 'Close the door on noise', 'Press once and the engine, the office and the street step back.', 'Soft where it matters', 'Cushions that adapt to your head and can be replaced.' ) ),
        'speakers' => array( "Full sound from every side\nTwo speakers become a pair\nButtons you find in the dark", "Sound\nPower: 30 W\nBluetooth: 5.3\nBattery\nLasts: Up to 20 hours\nMore\nWater: Splash proof", array( 'Fills the room, not the street', 'Warm and clear, also when it is turned down.', 'Goes where you go', 'A strap, rubber feet and a cover that does not mind rain.' ) ),
        'daily-tech' => array( "Same colours as the rest\nSeveral days between charges\nNo loud logos", "Battery\nLasts: Several days\nCharging: USB-C\nIn the box\nContents: Product, cable, short guide", array( 'Quiet company', 'It tells you what matters and leaves the rest.', 'Part of the family', 'Made in the same colours, so it looks like it belongs.' ) ),
    ),
);
