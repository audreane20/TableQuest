<?php
declare(strict_types=1);

// Prices are in cents. For example, 995 means $9.95 CAD.
return [
    'lunch' => [
        [
            'image' => 'grilled-cheese.webp',
            'price' => 1400,
            'en' => [
                'name' => 'Grilled cheese',
                'description' => 'Cheddar, sourdough, side salad',
            ],
            'fr' => [
                'name' => 'Sandwich au fromage grillé',
                'description' => 'Cheddar, pain au levain, salade',
            ],
        ],
        [
            'image' => 'garden-bowl.webp',
            'price' => 1700,
            'signature' => true,
            'en' => [
                'name' => 'Adventurer\'s Garden Bowl',
                'description' => 'Grains, chickpeas, roasted vegetables, lemon tahini and toasted seeds',
            ],
            'fr' => [
                'name' => 'Bol des aventuriers',
                'description' => 'Céréales, pois chiches, légumes rôtis, tahini citronné et graines grillées',
            ],
        ],
        [
            'image' => 'chicken-caesar-wrap.webp',
            'price' => 1650,
            'en' => [
                'name' => 'Chicken Caesar wrap',
                'description' => 'Grilled chicken, crisp bacon, tomato, romaine, Parmesan, Caesar dressing and thick-cut fries',
            ],
            'fr' => [
                'name' => 'Wrap César au poulet',
                'description' => 'Poulet grillé, bacon croustillant, tomate, romaine, parmesan, sauce César et frites épaisses',
            ],
        ],
        [
            'image' => 'soup.webp',
            'price' => 900,
            'en' => [
                'name' => 'Soup of the day',
                'description' => 'Seasonal vegetables, toasted bread',
            ],
            'fr' => [
                'name' => 'Soupe du jour',
                'description' => 'Légumes de saison, pain grillé',
            ],
        ],
    ],
    'dinner' => [
        [
            'image' => 'croque-blt.webp',
            'price' => 1850,
            'signature' => true,
            'en' => [
                'name' => 'TableQuest Croque BLT',
                'description' => 'Ham, crisp bacon, lettuce, tomato, Gruyère and browned béchamel on sourdough',
            ],
            'fr' => [
                'name' => 'Croque BLT TableQuest',
                'description' => 'Jambon, bacon croustillant, laitue, tomate, gruyère et béchamel gratinée sur pain au levain',
            ],
        ],
        [
            'image' => 'beef-burger.webp',
            'price' => 2200,
            'en' => [
                'name' => 'TableQuest burger',
                'description' => 'Beef, cheddar, lettuce, fries',
            ],
            'fr' => [
                'name' => 'Burger TableQuest',
                'description' => 'Bœuf, cheddar, laitue, frites',
            ],
        ],
        [
            'image' => 'veggie-burger.webp',
            'price' => 2100,
            'en' => [
                'name' => 'Veggie burger',
                'description' => 'Legume patty, vegetables, fries',
            ],
            'fr' => [
                'name' => 'Burger végé',
                'description' => 'Galette de légumineuses, légumes, frites',
            ],
        ],
        [
            'image' => 'nachos.webp',
            'price' => 1900,
            'en' => [
                'name' => 'Game-night nachos',
                'description' => 'Cheese, salsa, sour cream',
            ],
            'fr' => [
                'name' => 'Nachos de la tablée',
                'description' => 'Fromage, salsa, crème sure',
            ],
        ],
    ],
    'sides' => [
        [
            'image' => 'side-salad.webp',
            'price' => 700,
            'en' => [
                'name' => 'House green salad',
                'description' => 'Mixed greens, cucumber, cherry tomatoes, lemon vinaigrette',
            ],
            'fr' => [
                'name' => 'Salade verte',
                'description' => 'Laitues, concombre, tomates cerises, vinaigrette au citron',
            ],
        ],
        [
            'image' => 'sweet-potato-wedges.webp',
            'price' => 900,
            'en' => [
                'name' => 'Sweet potato wedges',
                'description' => 'Smoked paprika, aioli',
            ],
            'fr' => [
                'name' => 'Quartiers de patate douce',
                'description' => 'Paprika fumé, aïoli',
            ],
        ],
        [
            'image' => 'mac-and-cheese.webp',
            'price' => 1100,
            'en' => [
                'name' => 'Mac and cheese',
                'description' => 'Macaroni, creamy cheddar, toasted breadcrumbs',
            ],
            'fr' => [
                'name' => 'Macaroni au fromage',
                'description' => 'Pâtes, cheddar crémeux, chapelure dorée',
            ],
        ],
        [
            'image' => 'onion-rings-fries.webp',
            'price' => 1000,
            'signature' => true,
            'en' => [
                'name' => 'Crunchy Duo',
                'description' => 'Crispy onion rings, thick-cut fries, smoked paprika and house dip',
            ],
            'fr' => [
                'name' => 'Duo croustillant',
                'description' => 'Rondelles d’oignon panées, frites épaisses, paprika fumé et sauce maison',
            ],
        ],
    ],
    'desserts' => [
        [
            'image' => 'brownie-sundae.webp',
            'price' => 1100,
            'signature' => true,
            'en' => [
                'name' => 'Dice Roll Brownie Sundae',
                'description' => 'Warm brownie, vanilla ice cream, chocolate sauce, hazelnuts and a cherry',
            ],
            'fr' => [
                'name' => 'Coupe brownie Coup de dés',
                'description' => 'Brownie tiède, crème glacée à la vanille, sauce au chocolat, noisettes et cerise',
            ],
        ],
        [
            'image' => 'apple-crisp.webp',
            'price' => 950,
            'en' => [
                'name' => 'Apple crisp',
                'description' => 'Cinnamon apples, oat crumble and vanilla ice cream',
            ],
            'fr' => [
                'name' => 'Croustade aux pommes',
                'description' => 'Pommes à la cannelle, crumble à l’avoine et crème glacée à la vanille',
            ],
        ],
        [
            'image' => 'lemon-cheesecake.webp',
            'price' => 1000,
            'en' => [
                'name' => 'Lemon blueberry cheesecake',
                'description' => 'Baked cheesecake, blueberry compote and lemon zest',
            ],
            'fr' => [
                'name' => 'Gâteau au fromage citron et bleuets',
                'description' => 'Gâteau au fromage cuit, compote de bleuets et zeste de citron',
            ],
        ],
        [
            'image' => 'strawberry-shortcake.webp',
            'price' => 950,
            'en' => [
                'name' => 'Strawberry shortcake',
                'description' => 'Vanilla sponge, whipped cream and fresh strawberries',
            ],
            'fr' => [
                'name' => 'Gâteau sablé aux fraises',
                'description' => 'Génoise à la vanille, crème fouettée et fraises fraîches',
            ],
        ],
    ],
    'drinks' => [
        [
            'image' => 'lemonade.webp',
            'price' => 600,
            'en' => [
                'name' => 'House lemonade',
                'description' => 'Lemon and a little mint',
            ],
            'fr' => [
                'name' => 'Limonade maison',
                'description' => 'Citron et une touche de menthe',
            ],
        ],
        [
            'image' => 'coffee.webp',
            'price' => 350,
            'en' => [
                'name' => 'Filter coffee',
                'description' => 'Locally roasted',
            ],
            'fr' => [
                'name' => 'Café filtre',
                'description' => 'Torréfaction locale',
            ],
        ],
        [
            'image' => 'mocktail.webp',
            'price' => 900,
            'signature' => true,
            'en' => [
                'name' => 'One More Round Fizz',
                'description' => 'Berries, lemon, mint and sparkling water; alcohol-free',
            ],
            'fr' => [
                'name' => 'Encore un tour',
                'description' => 'Baies, citron, menthe et eau pétillante, sans alcool',
            ],
        ],
        [
            'image' => 'iced-tea.webp',
            'price' => 550,
            'en' => [
                'name' => 'House iced tea',
                'description' => 'Black tea, lemon, honey',
            ],
            'fr' => [
                'name' => 'Thé glacé maison',
                'description' => 'Thé noir, citron, miel',
            ],
        ],
    ],
    'alcoholic_drinks' => [
        [
            'image' => 'red-queen.webp',
            'price' => 1300,
            'en' => [
                'name' => 'Red Queen',
                'description' => 'Vodka, cranberry juice, lime, soda',
            ],
            'fr' => [
                'name' => 'La Reine rouge',
                'description' => 'Vodka, jus de canneberge, lime, soda',
            ],
        ],
        [
            'image' => 'golden-die.webp',
            'price' => 1400,
            'signature' => true,
            'en' => [
                'name' => 'Golden Die',
                'description' => 'Aged rum, pineapple juice, lemon, ginger',
            ],
            'fr' => [
                'name' => 'Le Dé doré',
                'description' => 'Rhum ambré, jus d’ananas, citron, gingembre',
            ],
        ],
        [
            'image' => 'plateau-spritz.webp',
            'price' => 1450,
            'en' => [
                'name' => 'Plateau Spritz',
                'description' => 'Bitter aperitif, sparkling wine, soda, orange',
            ],
            'fr' => [
                'name' => 'Spritz du Plateau',
                'description' => 'Apéritif amer, vin mousseux, soda, orange',
            ],
        ],
        [
            'image' => 'blonde-ale.webp',
            'price' => 950,
            'en' => [
                'name' => 'Local blonde ale',
                'description' => 'Draft blonde ale, 473 ml',
            ],
            'fr' => [
                'name' => 'Bière blonde locale',
                'description' => 'Bière blonde en fût, 473 ml',
            ],
        ],
    ],
];
