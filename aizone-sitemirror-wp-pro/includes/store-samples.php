<?php
/** Sample products of the ready-made store. Names and prices are invented; the pictures were drawn for this plugin. */
defined( 'ABSPATH' ) || exit;

return array(
    'categories' => array(
        'mobiles' => array( 'Mobiles and tablets', 'phone-one', 'A clear screen, a battery that lasts the day and room for your photos.' ),
        'computers' => array( 'Computers', 'laptop-air', 'Ready for work, study and everything in between.' ),
        'audio' => array( 'Audio', 'headphones', 'Full sound and a comfortable fit for long listening.' ),
        'watches' => array( 'Watches', 'watch-fit', 'Easy to read, light to wear and made for every day.' ),
        'fashion' => array( 'Fashion', 'hoodie', 'Soft, easy to wash and simple to combine.' ),
        'shoes' => array( 'Shoes and bags', 'sneaker', 'Made to be used every day, inside and outside.' ),
        'home' => array( 'Home', 'chair', 'A warm touch for the room you spend time in.' ),
        'kitchen' => array( 'Kitchen', 'kettle', 'Simple to use, simple to clean.' ),
    ),
    // picture, name, category, price, sale price, colour
    'products' => array(
        array( 'phone-one', 'Orbit One phone', 'mobiles', 58999, 49999, 'Blue' ),
        array( 'phone-lite', 'Orbit Lite phone', 'mobiles', 32999, 0, 'Green' ),
        array( 'phone-max', 'Orbit Max phone', 'mobiles', 94999, 86999, 'Black' ),
        array( 'phone-coral', 'Nova 5 phone, 128 GB', 'mobiles', 45999, 0, 'Red' ),
        array( 'phone-lilac', 'Nova 5 Plus phone, 256 GB', 'mobiles', 61999, 54999, 'Purple' ),
        array( 'tablet-ten', 'Slate 10 tablet with pen', 'mobiles', 72999, 64999, 'Grey' ),
        array( 'tablet-mini', 'Slate Mini tablet', 'mobiles', 46999, 0, 'Pink' ),
        array( 'laptop-air', 'Feather 14 laptop', 'computers', 189999, 169999, 'Grey' ),
        array( 'laptop-pro', 'Forge 16 laptop, 32 GB', 'computers', 289999, 0, 'Black' ),
        array( 'laptop-study', 'Study 15 laptop, 8 GB', 'computers', 114999, 99999, 'Blue' ),
        array( 'monitor', 'Wide view monitor, 27 inch', 'computers', 64999, 57999, 'Black' ),
        array( 'keyboard', 'Compact wireless keyboard', 'computers', 12999, 9999, 'White' ),
        array( 'mouse', 'Quiet wireless mouse', 'computers', 4999, 0, 'Black' ),
        array( 'headphones', 'Hush over-ear headphones', 'audio', 24999, 18999, 'Black' ),
        array( 'headphones-sand', 'Hush Studio headphones', 'audio', 34999, 0, 'Beige' ),
        array( 'earbuds', 'Pebble earbuds with case', 'audio', 11999, 7999, 'White' ),
        array( 'earbuds-navy', 'Pebble Sport earbuds', 'audio', 14999, 0, 'Blue' ),
        array( 'speaker', 'Boom portable speaker', 'audio', 16999, 12999, 'Green' ),
        array( 'speaker-red', 'Boom Mini speaker', 'audio', 9999, 0, 'Red' ),
        array( 'watch-fit', 'Pulse fitness watch', 'watches', 19999, 14999, 'Black' ),
        array( 'watch-fit-rose', 'Pulse Slim fitness watch', 'watches', 22999, 0, 'Pink' ),
        array( 'watch-classic', 'Field watch, leather strap', 'watches', 17999, 0, 'Brown' ),
        array( 'watch-gold', 'Dress watch, dark dial', 'watches', 28999, 23999, 'Black' ),
        array( 'tee', 'Soft cotton T-shirt', 'fashion', 1999, 1499, 'White' ),
        array( 'tee-stripe', 'Striped cotton T-shirt', 'fashion', 2299, 0, 'Blue' ),
        array( 'hoodie', 'Everyday hoodie', 'fashion', 5499, 3999, 'Green' ),
        array( 'dress', 'Summer dress with dots', 'fashion', 6999, 0, 'Red' ),
        array( 'cap', 'Trail cap', 'fashion', 1799, 1299, 'Blue' ),
        array( 'shades', 'Round-edge sunglasses', 'fashion', 3999, 0, 'Black' ),
        array( 'sneaker', 'Stride running shoes', 'shoes', 12999, 8999, 'Blue' ),
        array( 'sneaker-white', 'Court everyday shoes', 'shoes', 9999, 0, 'White' ),
        array( 'sneaker-black', 'Stride Night running shoes', 'shoes', 13999, 10999, 'Black' ),
        array( 'backpack', 'City backpack, 22 L', 'shoes', 7999, 5999, 'Grey' ),
        array( 'backpack-green', 'Trail backpack, 30 L', 'shoes', 10999, 0, 'Green' ),
        array( 'handbag', 'Day handbag', 'shoes', 14999, 11999, 'Brown' ),
        array( 'chair', 'Lounge chair, soft fabric', 'home', 34999, 27999, 'Green' ),
        array( 'sofa', 'Two-seat sofa', 'home', 89999, 0, 'Blue' ),
        array( 'lamp', 'Table lamp with fabric shade', 'home', 8999, 6499, 'Red' ),
        array( 'lamp-desk', 'Reading lamp', 'home', 6999, 0, 'Black' ),
        array( 'plant', 'Leafy plant in a pot', 'home', 3499, 0, 'White' ),
        array( 'kettle', 'Steel kettle, 1.7 L', 'kitchen', 7999, 5999, 'Grey' ),
        array( 'mug', 'Big morning mug', 'kitchen', 1299, 0, 'White' ),
        array( 'pan', 'Non-stick frying pan', 'kitchen', 4999, 3799, 'Red' ),
        array( 'bottle', 'Insulated bottle, 750 ml', 'kitchen', 2999, 2199, 'Blue' ),
        array( 'blender', 'Smoothie blender', 'kitchen', 15999, 0, 'Red' ),
    ),

    /*
     * Choices: attribute => values. A value is a name, or name => price difference.
     * A colour may bring its own picture: name => picture file.
     */
    'choices' => array(
        'phone-one'  => array( 'memory' => array( '6 GB + 128 GB' => 0, '8 GB + 128 GB' => 4000, '8 GB + 256 GB' => 11000 ), 'colour' => array( 'Blue' => 'phone-one', 'Black' => 'phone-one-black', 'Green' => 'phone-one-green' ) ),
        'phone-max'  => array( 'memory' => array( '8 GB + 256 GB' => 0, '12 GB + 256 GB' => 7000, '12 GB + 512 GB' => 19000 ), 'colour' => array( 'Black' => 'phone-max', 'Beige' => 'phone-max-sand' ) ),
        'phone-lite' => array( 'memory' => array( '4 GB + 64 GB' => 0, '4 GB + 128 GB' => 3500, '6 GB + 128 GB' => 6000 ) ),
        'laptop-air' => array( 'memory' => array( '8 GB + 256 GB' => -20000, '16 GB + 512 GB' => 0, '16 GB + 1 TB' => 24000 ) ),
        'headphones' => array( 'colour' => array( 'Black' => 'headphones', 'Blue' => 'headphones-blue' ) ),
        'tee'        => array( 'colour' => array( 'White' => 'tee', 'Black' => 'tee-black', 'Green' => 'tee-sage' ), 'size' => array( 'S' => 0, 'M' => 0, 'L' => 0, 'XL' => 200 ) ),
        'hoodie'     => array( 'colour' => array( 'Green' => 'hoodie', 'Blue' => 'hoodie-navy', 'Beige' => 'hoodie-sand' ), 'size' => array( 'S' => 0, 'M' => 0, 'L' => 0, 'XL' => 300 ) ),
        'dress'      => array( 'colour' => array( 'Red' => 'dress', 'Blue' => 'dress-navy' ), 'size' => array( 'S' => 0, 'M' => 0, 'L' => 0 ) ),
        'sneaker'    => array( 'colour' => array( 'Blue' => 'sneaker', 'White' => 'sneaker-white', 'Black' => 'sneaker-black' ), 'size' => array( '40' => 0, '41' => 0, '42' => 0, '43' => 0, '44' => 0 ) ),
        'chair'      => array( 'colour' => array( 'Green' => 'chair', 'Yellow' => 'chair-mustard' ) ),
        'sofa'       => array( 'colour' => array( 'Blue' => 'sofa', 'Green' => 'sofa-green' ) ),
        'bottle'     => array( 'colour' => array( 'Blue' => 'bottle', 'Pink' => 'bottle-rose' ) ),
    ),
    // More pictures of a product.
    'gallery' => array(
        'phone-one' => array( 'phone-one-front', 'phone-one-back', 'phone-one-camera' ), 'phone-max' => array( 'phone-max-front', 'phone-max-back', 'phone-max-camera' ),
        'headphones' => array( 'headphones-near' ), 'tee' => array( 'tee-near' ), 'hoodie' => array( 'hoodie-near' ), 'sneaker' => array( 'sneaker-near' ), 'laptop-air' => array( 'laptop-air-near' ), 'watch-fit' => array( 'watch-fit-near' ),
        'chair' => array( 'chair-near' ), 'sofa' => array( 'sofa-near' ), 'backpack' => array( 'backpack-near' ), 'kettle' => array( 'kettle-near' ), 'earbuds' => array( 'earbuds-near' ), 'handbag' => array( 'handbag-near' ), 'speaker' => array( 'speaker-near' ),
    ),
    // Bought together.
    'together' => array(
        'phone-one' => array( 'earbuds', 'watch-fit' ), 'phone-max' => array( 'earbuds-navy', 'speaker' ), 'phone-lite' => array( 'earbuds' ), 'laptop-air' => array( 'mouse', 'keyboard' ), 'laptop-pro' => array( 'mouse', 'monitor' ), 'laptop-study' => array( 'mouse', 'backpack' ),
        'tee' => array( 'cap', 'shades' ), 'hoodie' => array( 'cap', 'backpack' ), 'sneaker' => array( 'cap', 'backpack' ), 'chair' => array( 'lamp', 'plant' ), 'sofa' => array( 'lamp', 'plant' ), 'kettle' => array( 'mug' ),
    ),
    // Highlights, specifications and description, by category. Examples to write over.
    'details' => array(
        'mobiles'   => array( "6.5 inch screen with smooth scrolling\nMain camera with a clear night mode\nBattery made for a full day\nFast charging, cable in the box", "Screen\nSize: 6.5 inch\nType: AMOLED\nRefresh rate: 120 Hz\nCamera\nMain camera: 50 megapixel\nFront camera: 16 megapixel\nBattery\nCapacity: 5000 mAh\nCharging: 33 W, USB-C\nIn the box\nContents: Phone, cable, short guide\nGuarantee: Write your own guarantee here", array( 'A screen that is easy on the eyes', 'Bright enough for a sunny street and soft enough for the evening. Text stays sharp, and scrolling feels smooth.', 'Photos that come out right', 'Point and press. The camera chooses the light for you, by day and by night.' ) ),
        'computers' => array( "Starts in seconds\nQuiet while you work\nLight enough to carry every day\nAll the usual connections", "Performance\nProcessor: 8 cores\nStorage type: Fast SSD\nConnections\nPorts: 2 × USB-C, 1 × USB-A, HDMI\nWireless: Wi-Fi 6, Bluetooth 5.3\nIn the box\nContents: Device, power adapter\nGuarantee: Write your own guarantee here", array( 'Made for a full working day', 'Open it and go on where you stopped. It stays quiet and cool, also with many windows open.', 'Everything has its place', 'The connections you use most are on the side where you expect them.' ) ),
        'audio'     => array( "Full, balanced sound\nSoft fit for long listening\nUp to 30 hours of music\nConnects to two devices", "Sound\nDriver: 40 mm\nMicrophone: Yes, for calls\nBattery\nPlaying time: 30 hours\nCharging: USB-C\nIn the box\nContents: Product, cable, short guide\nGuarantee: Write your own guarantee here", array( 'Hear more of the music', 'Warm bass, clear voices and no hiss. Good for a quiet evening and for a busy bus.', 'Comfort first', 'Soft where it touches you and light enough to forget.' ) ),
        'watches'   => array( "Easy to read in the sun\nSoft strap, quick to change\nSafe in the rain\nLight on the wrist", "Watch\nCase: 42 mm\nGlass: Hardened\nWater: Safe in rain and while washing hands\nStrap\nWidth: 20 mm\nIn the box\nContents: Watch, short guide\nGuarantee: Write your own guarantee here", array( 'The time at a glance', 'Clear numbers and a calm face. You see what you need without searching.' ) ),
        'fashion'   => array( "Soft fabric that keeps its shape\nEasy to combine\nMachine wash at 30 °C", "Fabric and care\nMaterial: 100% cotton\nFit: Regular\nWashing: 30 °C, do not bleach\nIroning: Low heat, inside out", array( 'Your new everyday favourite', 'Soft from the first day and still in shape after many washes. Wear it alone or under a jacket.', 'Find your size', 'Between two sizes? Take the larger one for a loose fit.' ) ),
        'shoes'     => array( "Comfortable from the first step\nGood grip on wet streets\nEasy to clean", "Details\nOutside: Textile\nInside: Soft lining\nSole: Rubber\nCare: Wipe with a damp cloth", array( 'Ready for a long day', 'A soft inside, a firm sole and room for your toes. Made to be used, not only to be looked at.' ) ),
        'home'      => array( "Fits small and large rooms\nSolid and stable\nQuick to put together", "Details\nMaterial: Wood and fabric\nPutting together: About 15 minutes, tools included\nCare: Vacuum or wipe with a dry cloth", array( 'A warm touch for your room', 'Calm lines and a colour that goes with what you have. Pull it closer and stay a little longer.' ) ),
        'kitchen'   => array( "Simple to use\nEasy to clean\nSafe materials", "Details\nMaterial: Steel\nCleaning: By hand, warm water\nIn the box\nContents: Product, short guide\nGuarantee: Write your own guarantee here", array( 'Small help, every morning', 'It does one job and does it well. Wash it by hand and it is ready again.' ) ),
    ),
);
