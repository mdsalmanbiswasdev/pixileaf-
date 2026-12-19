USE pixileaf;
INSERT IGNORE INTO categories(name,slug,description) VALUES
('Fruit Plants','fruit-plants','Demo fruit-bearing and grafted plants.'),
('Indoor Plants','indoor-plants','Demo plants for indoor spaces.'),
('Flowering Plants','flowering-plants','Demo flowering plants.'),
('Outdoor Plants','outdoor-plants','Demo outdoor plants.'),
('Medicinal Plants','medicinal-plants','Demo medicinal plants.'),
('Seeds','seeds','Demo seeds.'),
('Pots','pots','Demo planters and pots.'),
('Gardening Accessories','accessories','Demo gardening essentials.');

INSERT IGNORE INTO products(category_id,sku,name,slug,botanical_name,description,price_paise,compare_at_paise,stock,height_cm,pot_size,care_sunlight,care_watering,is_active,is_demo,is_featured)
SELECT id,'DEMO-MANGO-001','Mango Grafted Plant','mango-grafted-plant','Mangifera indica','DEMO PRODUCT — replace details and stock before selling. Grafted mango sapling in a nursery pot.',49900,NULL,0,'30–45 cm','Nursery bag','Full sun','Water when topsoil begins to dry',1,1,1 FROM categories WHERE slug='fruit-plants';
INSERT IGNORE INTO products(category_id,sku,name,slug,botanical_name,description,price_paise,compare_at_paise,stock,height_cm,pot_size,care_sunlight,care_watering,is_active,is_demo,is_featured)
SELECT id,'DEMO-MACADAMIA-001','Macadamia Nut Plant','macadamia-nut-plant','Macadamia integrifolia','DEMO PRODUCT — confirm regional suitability and supply before listing.',69900,NULL,0,'30–45 cm','Nursery bag','Bright sun','Keep soil evenly moist, not waterlogged',1,1,1 FROM categories WHERE slug='fruit-plants';
INSERT IGNORE INTO products(category_id,sku,name,slug,botanical_name,description,price_paise,compare_at_paise,stock,height_cm,pot_size,care_sunlight,care_watering,is_active,is_demo,is_featured)
SELECT id,'DEMO-GUAVA-001','Guava Plant','guava-plant','Psidium guajava','DEMO PRODUCT — sample listing; inventory is zero until verified.',29900,NULL,0,'30–45 cm','Nursery bag','Full sun','Water when topsoil dries',1,1,1 FROM categories WHERE slug='fruit-plants';
INSERT IGNORE INTO products(category_id,sku,name,slug,botanical_name,description,price_paise,compare_at_paise,stock,height_cm,pot_size,care_sunlight,care_watering,is_active,is_demo,is_featured)
SELECT id,'DEMO-LEMON-001','Lemon Plant','lemon-plant','Citrus limon','DEMO PRODUCT — sample listing; inventory is zero until verified.',34900,NULL,0,'30–45 cm','Nursery bag','Full sun','Water regularly with good drainage',1,1,1 FROM categories WHERE slug='fruit-plants';
INSERT IGNORE INTO products(category_id,sku,name,slug,botanical_name,description,price_paise,compare_at_paise,stock,height_cm,pot_size,care_sunlight,care_watering,is_active,is_demo,is_featured)
SELECT id,'DEMO-MONEY-001','Money Plant','money-plant','Epipremnum aureum','DEMO PRODUCT — sample listing; inventory is zero until verified.',19900,NULL,0,'20–30 cm','Nursery pot','Bright indirect light','Water when the top layer is dry',1,1,1 FROM categories WHERE slug='indoor-plants';
INSERT IGNORE INTO products(category_id,sku,name,slug,botanical_name,description,price_paise,compare_at_paise,stock,height_cm,pot_size,care_sunlight,care_watering,is_active,is_demo,is_featured)
SELECT id,'DEMO-LILY-001','Peace Lily','peace-lily','Spathiphyllum wallisii','DEMO PRODUCT — sample listing; inventory is zero until verified.',39900,NULL,0,'25–35 cm','Nursery pot','Medium indirect light','Keep lightly moist',1,1,1 FROM categories WHERE slug='indoor-plants';
INSERT IGNORE INTO products(category_id,sku,name,slug,botanical_name,description,price_paise,compare_at_paise,stock,height_cm,pot_size,care_sunlight,care_watering,is_active,is_demo,is_featured)
SELECT id,'DEMO-ROSE-001','Rose Plant','rose-plant','Rosa','DEMO PRODUCT — sample listing; inventory is zero until verified.',24900,NULL,0,'25–35 cm','Nursery pot','Full sun','Water at soil level',1,1,1 FROM categories WHERE slug='flowering-plants';
INSERT IGNORE INTO product_images(product_id,image_path,alt_text,is_primary,sort_order)
SELECT id,'/assets/images/plant-placeholder.svg',CONCAT('Demo plant image placeholder for ',name),1,0 FROM products WHERE is_demo=1;
