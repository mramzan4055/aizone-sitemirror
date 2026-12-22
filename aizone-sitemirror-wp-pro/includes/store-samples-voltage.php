<?php
/** Sample products of the voltage store. Names and prices are invented; the pictures were modelled for this plugin. */
defined( 'ABSPATH' ) || exit;

return array(
    'categories' => array(
        'tv-sound' => array( 'TV and sound', 'e-tv-x', 'Large pictures and clear voices.' ),
        'computing' => array( 'Computers', 'e-lap-silver', 'For work, study and everything between.' ),
        'cameras' => array( 'Cameras', 'e-cam-black', 'For pictures you want to print.' ),
        'kitchen-machines' => array( 'Kitchen', 'e-coffee-red', 'Machines that are easy to clean.' ),
        'home-machines' => array( 'Home', 'e-wash-white', 'Quiet helpers for the daily work.' ),
    ),
    'products' => array(
        array( 'e-tv-x', 'Vista 55 inch 4K television', 'tv-sound', 189999, 164999, 'Black' ),
        array( 'e-wash-white', 'Calm 8 washing machine, 8 kg', 'home-machines', 129999, 114999, 'White' ),
        array( 'e-lap-silver', 'Leaf 14 laptop', 'computing', 219999, 0, 'Silver' ),
        array( 'e-coffee-red', 'Bar One coffee machine', 'kitchen-machines', 64999, 54999, 'Red' ),
        array( 'e-fridge-steel', 'Wide 4-door refrigerator', 'kitchen-machines', 319999, 0, 'Silver' ),
        array( 'e-cam-black', 'Frame system camera with lens', 'cameras', 239999, 214999, 'Black' ),
        array( 'e-tv2-x', 'Vista 43 inch 4K television', 'tv-sound', 124999, 0, 'Black' ),
        array( 'e-bar-x', 'Sound bar with bass speaker', 'tv-sound', 59999, 47999, 'Black' ),
        array( 'e-mon-x', 'Desk 27 inch monitor', 'computing', 74999, 0, 'White' ),
        array( 'e-micro-x', 'Quick 25 L microwave', 'kitchen-machines', 34999, 28999, 'White' ),
        array( 'e-ac-x', 'Breeze air conditioner, 1.5 ton', 'home-machines', 174999, 0, 'White' ),
        array( 'e-vac-x', 'Glide cordless vacuum', 'home-machines', 54999, 44999, 'Yellow' ),
        array( 'e-router-x', 'Reach Wi-Fi router', 'computing', 18999, 0, 'White' ),
    ),
    'choices' => array(
        'e-lap-silver' => array( 'memory' => array( '16 GB + 512 GB' => 0, '32 GB + 1 TB' => 52000 ), 'colour' => array( 'Silver' => 'e-lap-silver', 'Black' => 'e-lap-black' ) ),
        'e-cam-black' => array( 'colour' => array( 'Black' => 'e-cam-black', 'Silver' => 'e-cam-silver' ) ),
        'e-fridge-steel' => array( 'colour' => array( 'Silver' => 'e-fridge-steel', 'Black' => 'e-fridge-black' ) ),
        'e-wash-white' => array( 'colour' => array( 'White' => 'e-wash-white', 'Grey' => 'e-wash-grey' ) ),
        'e-coffee-red' => array( 'colour' => array( 'Red' => 'e-coffee-red', 'Black' => 'e-coffee-black' ) ),
    ),
    'gallery' => array(
        'e-tv-x' => array( 'e-tv-x-side' ),
        'e-lap-silver' => array( 'e-lap-silver-near', 'e-lap-silver-side' ),
        'e-cam-black' => array( 'e-cam-black-front', 'e-cam-black-near' ),
        'e-fridge-steel' => array( 'e-fridge-steel-near' ),
        'e-wash-white' => array( 'e-wash-white-near' ),
        'e-coffee-red' => array( 'e-coffee-red-near' ),
    ),
    'together' => array(
        'e-tv-x' => array( 'e-bar-x', 'e-router-x' ),
        'e-tv2-x' => array( 'e-bar-x' ),
        'e-lap-silver' => array( 'e-mon-x', 'e-router-x' ),
        'e-coffee-red' => array( 'e-micro-x' ),
    ),
    'details' => array(
        'tv-sound' => array( "Clear picture in a bright room\nVoices that are easy to follow\nOne remote for everything", "Picture\nResolution: 4K\nRefresh rate: 120 Hz\nConnections\nHDMI: 4\nUSB: 2\nMore\nGuarantee: Write your own guarantee here", array( 'Dark scenes, visible', 'You see what happens, also at noon with the curtains open.', 'Sound that fills the room', 'Clear speech first, bass when the film asks for it.' ) ),
        'computing' => array( "Quiet, also under load\nReady in seconds\nAll the ports you still need", "Connections\nUSB-C: 2\nUSB-A: 1\nHDMI: 1\nMore\nGuarantee: Write your own guarantee here", array( 'Made for long days', 'A calm keyboard, a matt screen and a battery that keeps up.', 'Light to carry', 'Fits in every bag and weighs less than a bottle of water and lunch.' ) ),
        'cameras' => array( "Focus finds faces by itself\nDials for people who like dials\nPhotos on your phone in seconds", "Picture\nSensor: 24 megapixel\nVideo: 4K\nMore\nLens: 28–70 mm\nGuarantee: Write your own guarantee here", array( 'Easy to start, hard to outgrow', 'Leave it on automatic, or take over one dial at a time.', 'Made for light', 'The large sensor keeps colours natural, also in the evening.' ) ),
        'kitchen-machines' => array( "Parts come off for washing\nQuiet\nClear buttons", "Size\nWidth: Write your own size\nHeight: Write your own size\nMore\nEnergy: Write your own rating\nGuarantee: Write your own guarantee here", array( 'Quick on busy mornings', 'Press once and get on with the rest.', 'Easy to clean', 'Smooth surfaces and parts that go in the dishwasher.' ) ),
        'home-machines' => array( "Quiet enough for an open door\nUses only what it needs\nSimple programme choice", "Size\nWidth: Write your own size\nHeight: Write your own size\nMore\nEnergy: Write your own rating\nGuarantee: Write your own guarantee here", array( 'Does its work and says nothing', 'Made for homes where people sleep, study and talk.', 'Honest programmes', 'A few that you use, instead of thirty that you do not.' ) ),
    ),
);
