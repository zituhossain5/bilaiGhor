<?php

return [
    // The directory and cover image identify only customer-facing campaign assets.
    // Every other image in that directory is included in the matching card slider.
    // product_code is an audited seed reference. Migrations resolve it to the
    // product ID in each database; checkout uses only the saved DB mapping.
    'product_names' => [
        'P0001' => 'Bellotta Pouch Adult Tuna & Chicken Flavor 85g',
        'P0254' => 'Bellotta Pouch Tuna & Salmon Wet Cat Food – 85g',
        'P0244' => 'Dr. Clump Clumping Cat Litter Lemon Flavor 10 Ltr',
        'P0237' => 'Whiskas Dry Cat Food Adult 1+ Years Tuna 3kg',
        'P0239' => 'PawPaw Can Adult 1+ Years Fish in Jelly 400g',
        'P0240' => 'Cat Grass 6pcs Teething Stick Chicken Flavor for Cat 30g',
        'P0243' => 'Nekko Pouch Tuna in Jelly Cat Wet Food – 70g',
        'P0249' => 'SmartHeart Dry Cat Food Adult Chicken and Tuna 1.2kg',
        'P0252' => 'Taipet Furry Feast Lickable Cat Treat 1pcs Chicken Flavor – 15g',
        'P0258' => 'Wanpy Creamy Treats for Cats Tuna – (5x14g)',
        'P0265' => 'Pet Hair Remover Grooming Glove',
        'P0267' => 'Taipet Creamy Cat Treats Chicken and Tuna Flavor 5 pcs 5*15g',
        'P0270' => 'Adjustable Pearl Bow Cat Collar with Bell for Cat',
        'P0271' => 'Pet Single Side Flea Removal Comb for Cats',
        'P0274' => 'Taipet Premium Chicken Milk & Fish Dry Cat Food for Kitten 400g',
        'P0276' => 'Helminticide-L Deworming Tablet For Cats & Dogs (1 Tablet)',
        'P0279' => 'Nekko Kitten Pouch Tuna Mousse Wet Cat Food - 70g',
        'P0282' => 'China Spot On Flea Killer for Cat & Dog 2.5ml',
        'P0283' => 'Rechargeable Cat Chirping Roller Ball with Motion Sensor',
        'P0285' => 'Interactive 3-Tier Cat Ball Tower Toy with Spring Feather',
        'P0286' => 'Interactive Cat Teaser Wand with Fish, Feather & Bell',
    ],
    'combos' => [
        [
            'name' => 'Kitten Welcome Box',
            'regular_price' => 660,
            'offer_price' => 569,
            'image_dir' => 'Kitten Welcome Box',
            'cover_image' => 'bilai-ghor-cat-care-combo-pack-6-in-1-bangladesh.png',
            'items' => [
                ['name' => 'Taipet Kitten Dry Food (400g)', 'quantity' => 1, 'product_code' => 'P0274'],
                ['name' => 'Nekko Pouch (70g)', 'quantity' => 2, 'product_code' => 'P0279'],
                ['name' => 'Cat Bow Collar', 'quantity' => 1, 'product_code' => 'P0270'],
                ['name' => 'Teaser Toy', 'quantity' => 1, 'product_code' => 'P0286'],
                ['name' => 'Deworming Tablet', 'quantity' => 1, 'product_code' => 'P0276'],
                ['name' => 'Single Treat', 'quantity' => 2, 'product_code' => 'P0252'],
            ],
        ],
        [
            'name' => 'Monthly Ration Combo',
            'regular_price' => 1570,
            'offer_price' => 1399,
            'image_dir' => 'Monthly Ration Combo',
            'cover_image' => 'cat-care-combo-pack-bangladesh-bilai-ghor.png',
            'items' => [
                ['name' => 'SmartHeart Dry Food 1.2kg', 'quantity' => 1, 'product_code' => 'P0249'],
                // The offer ships Lemon 10L; the illustrative asset shows 5L.
                ['name' => 'Dr. Clump Cat Litter (10 Ltr Pack)', 'quantity' => 1, 'product_code' => 'P0244'],
                ['name' => 'Bellotta Pouch Tuna & Salmon Wet Cat Food – 85g', 'quantity' => 2, 'product_code' => 'P0254'],
                ['name' => 'Deworming Tablet', 'quantity' => 1, 'product_code' => 'P0276'],
            ],
        ],
        [
            'name' => 'Winter Care and Hydration Box',
            'regular_price' => 1200,
            'offer_price' => 1049,
            'image_dir' => 'Winter Care and Hydration Box',
            'cover_image' => 'bilai-ghor-cat-care-combo-pack-bangladesh.png',
            'items' => [
                ['name' => 'Pet Hair Removal Glove', 'quantity' => 1, 'product_code' => 'P0265'],
                ['name' => 'Pet Flea Removal Comb', 'quantity' => 1, 'product_code' => 'P0271'],
                ['name' => 'Cat Grass Teething Stick', 'quantity' => 1, 'product_code' => 'P0240'],
                ['name' => 'PawPaw Can 400g', 'quantity' => 1, 'product_code' => 'P0239'],
                ['name' => 'Nekko Pouch', 'quantity' => 2, 'product_code' => 'P0243'],
                ['name' => 'Wanpy Cat Treat (5x14g)', 'quantity' => 1, 'product_code' => 'P0258'],
            ],
        ],
        [
            'name' => 'Tower Toy Single Hero Deal',
            'regular_price' => 850,
            'offer_price' => 679,
            'image_dir' => 'Tower Toy Single Hero Deal',
            'cover_image' => '3-tier-cat-ball-tower-toy-spring-feather-bilai-ghor-bd.png',
            'items' => [
                ['name' => 'Tower Toy (3-Tier Cat Ball Tower)', 'quantity' => 1, 'product_code' => 'P0285'],
            ],
        ],
        [
            'name' => 'Health & Hygiene Shield',
            'regular_price' => 810,
            'offer_price' => 649,
            'image_dir' => 'Health & Hygiene Sheild', // Existing asset folder spelling.
            'cover_image' => 'bilaighor-cat-care-combo-pack-flea-killer-dewormer-comb-treats.png',
            'items' => [
                ['name' => 'Flea Killer (2.5ml Spot On)', 'quantity' => 1, 'product_code' => 'P0282'],
                ['name' => 'Deworming Tablet', 'quantity' => 2, 'product_code' => 'P0276'],
                ['name' => 'Pet Comb (Flea Removal Comb)', 'quantity' => 1, 'product_code' => 'P0271'],
                ['name' => 'Cat Grass Teething Stick (6pcs/30g)', 'quantity' => 1, 'product_code' => 'P0240'],
                ['name' => 'Taipet Treat (5x15g)', 'quantity' => 1, 'product_code' => 'P0267'],
            ],
        ],
        [
            'name' => 'Mega Stock-Up Box',
            'regular_price' => 3239,
            'offer_price' => 2849,
            'image_dir' => 'Mega Stock-UP Box', // Existing asset folder capitalization.
            'cover_image' => 'cat-care-combo-pack-bangladesh-bilai-ghor.png',
            'items' => [
                ['name' => 'Whiskas Dry Food (3kg)', 'quantity' => 1, 'product_code' => 'P0237'],
                // The offer ships Lemon 10L; the illustrative asset shows 5L.
                ['name' => 'Cat Litter (Dr. Clump 10L)', 'quantity' => 1, 'product_code' => 'P0244'],
                ['name' => 'Rechargeable Toy (Motion Sensor Ball)', 'quantity' => 1, 'product_code' => 'P0283'],
                ['name' => 'Flea Killer (2.5ml)', 'quantity' => 1, 'product_code' => 'P0282'],
                ['name' => 'Deworming Tablet', 'quantity' => 1, 'product_code' => 'P0276'],
                ['name' => 'Nekko Pouch (70g)', 'quantity' => 2, 'product_code' => 'P0243'],
            ],
        ],
    ],
];
