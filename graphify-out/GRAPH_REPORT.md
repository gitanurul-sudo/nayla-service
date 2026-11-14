# Graph Report - nayla-service-main  (2026-11-14)

## Corpus Check
- 59 files · ~38,262 words
- Verdict: corpus is large enough that graph structure adds value.
- Unclassified: 37 file(s) not represented in the graph (top: .css 18, (none) 16, .example 1)
- WARNING: 37 of 110 files seen (34%) have no supported extractor and are missing from this graph entirely. It may look complete while representing only part of the codebase.

## Summary
- 224 nodes · 220 edges · 44 communities (10 shown, 34 thin omitted)
- Extraction: 92% EXTRACTED · 8% INFERRED · 0% AMBIGUOUS · INFERRED: 18 edges (avg confidence: 0.78)
- Token cost: 1,500 input · 750 output

## Community Hubs (Navigation)
- Composer PSR Autoloading
- Frontend Assets & Dependencies
- Customer Service Catalog & Media
- Database User Schema Migrations
- Customer Controllers & HTTP
- Database Factory & Cache Config
- User Model & Database Seeders
- PHP Development Dependencies
- Laravel Application Service Provider
- Application Bootstrap & Middleware
- Composer Package Plugin Config
- Admin & Technician Portals
- Composer Lifecycle Scripts
- Application Feature Tests
- PHPUnit Unit Tests

## God Nodes (most connected - your core abstractions)
1. `Customer Service Portal` - 17 edges
2. `require-dev` - 8 edges
3. `TestCase` - 7 edges
4. `User` - 6 edges
5. `scripts` - 6 edges
6. `config` - 5 edges
7. `homeController` - 4 edges
8. `AppServiceProvider` - 4 edges
9. `require` - 4 edges
10. `psr-4` - 4 edges

## Surprising Connections (you probably didn't know these)
- `Bypass Iphone Service Asset` --references--> `Customer Service Portal`  [INFERRED]
  public/images/layanan/bypass-iphone.jpg → README.md
- `Charging Port Service Asset` --references--> `Customer Service Portal`  [INFERRED]
  public/images/layanan/charging-port.jpg → README.md
- `Ganti Baterai Service Asset` --references--> `Customer Service Portal`  [INFERRED]
  public/images/layanan/ganti-baterai.jpg → README.md
- `Ganti Layar Service Asset` --references--> `Customer Service Portal`  [INFERRED]
  public/images/layanan/ganti-layar.jpg → README.md
- `Hydrogel Service Asset` --references--> `Customer Service Portal`  [INFERRED]
  public/images/layanan/hydrogel.jpg → README.md

## Import Cycles
- None detected.

## Hyperedges (group relationships)
- **Device Repair Service Catalog Assets** — public_images_layanan_ganti_layar_service_asset, public_images_layanan_ganti_baterai_service_asset, public_images_layanan_perbaikan_mesin_service_asset, public_images_layanan_charging_port_service_asset [INFERRED 0.85]

## Communities (44 total, 34 thin omitted)

### Community 0 - "Composer PSR Autoloading"
Cohesion: 0.08
Nodes (23): autoload-dev, psr-4, description, keywords, license, minimum-stability, name, prefer-stable (+15 more)

### Community 1 - "Frontend Assets & Dependencies"
Cohesion: 0.13
Nodes (18): devDependencies, axios@^1.7.4, concurrently@^9.0.1, laravel-vite-plugin@^1.2.0, tailwindcss@^4.0.0, @tailwindcss/vite@^4.0.0, vite@^6.0.11, private (+10 more)

### Community 2 - "Customer Service Catalog & Media"
Cohesion: 0.07
Nodes (23): customer.sections.konsultasi, customer.sections.layanan, customer.sections.lokasi, customer.sections.status, Bypass Iphone Service Asset, Charging Port Service Asset, Ganti Baterai Service Asset, Ganti Layar Service Asset (+15 more)

### Community 3 - "Database User Schema Migrations"
Cohesion: 0.16
Nodes (8): {closure#1}(), {closure#2}(), {closure#3}(), {closure#1}(), {closure#2}(), {closure#1}(), {closure#2}(), {closure#3}()

### Community 4 - "Customer Controllers & HTTP"
Cohesion: 0.13
Nodes (3): Controller, homeController, POST /customer/konsultasi()

### Community 7 - "PHP Development Dependencies"
Cohesion: 0.40
Nodes (5): autoload, psr-4, App\\, Database\\Factories\\, Database\\Seeders\\

### Community 10 - "Composer Package Plugin Config"
Cohesion: 0.29
Nodes (7): pestphp/pest-plugin, php-http/discovery, config, allow-plugins, optimize-autoloader, preferred-install, sort-packages

### Community 11 - "Admin & Technician Portals"
Cohesion: 0.40
Nodes (5): dev-master, extra, branch-alias, laravel, dont-discover

### Community 12 - "Composer Lifecycle Scripts"
Cohesion: 0.33
Nodes (6): scripts, dev, post-autoload-dump, post-create-project-cmd, post-root-package-install, post-update-cmd

### Community 13 - "Application Feature Tests"
Cohesion: 0.18
Nodes (3): ExampleTest, TestDatabaseIsolationTest, TestCase

## Knowledge Gaps
- **19 isolated node(s):** `customer.sections.layanan`, `customer.sections.lokasi`, `customer.sections.konsultasi`, `customer.sections.status`, `Konsultasi Pelanggan` (+14 more)
  These have ≤1 connection - possible missing edges or undocumented components. (Counts symbols only; 131 node(s) total have ≤1 connection when file, concept and rationale nodes are included.)
- **34 thin communities (<3 nodes) omitted from report** — run `graphify query` to explore isolated nodes.

## Suggested Questions
_Questions this graph is uniquely positioned to answer:_

- **Why does `config` connect `Composer Package Plugin Config` to `Composer PSR Autoloading`?**
  _High betweenness centrality (0.010) - this node is a cross-community bridge._
- **Are the 14 inferred relationships involving `Customer Service Portal` (e.g. with `Bypass Iphone Service Asset` and `Charging Port Service Asset`) actually correct?**
  _`Customer Service Portal` has 14 INFERRED edges - model-reasoned connections that need verification._
- **What connects `customer.sections.layanan`, `customer.sections.lokasi`, `customer.sections.konsultasi` to the rest of the system?**
  _19 weakly-connected nodes found - possible documentation gaps or missing edges._
- **Should `Composer PSR Autoloading` be split into smaller, more focused modules?**
  _Cohesion score 0.08333333333333333 - nodes in this community are weakly interconnected._
- **Should `Frontend Assets & Dependencies` be split into smaller, more focused modules?**
  _Cohesion score 0.12554112554112554 - nodes in this community are weakly interconnected._
- **Should `Customer Service Catalog & Media` be split into smaller, more focused modules?**
  _Cohesion score 0.07142857142857142 - nodes in this community are weakly interconnected._
- **Should `Customer Controllers & HTTP` be split into smaller, more focused modules?**
  _Cohesion score 0.1323529411764706 - nodes in this community are weakly interconnected._