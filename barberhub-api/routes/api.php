<?php

declare(strict_types=1);

require base_path('src/Shared/Infrastructure/Http/routes.php');
require base_path('src/Identity/Users/Infrastructure/Http/routes.php');
require base_path('src/Catalog/Barbershops/Infrastructure/Http/routes.php');
require base_path('src/Catalog/Services/Infrastructure/Http/routes.php');
require base_path('src/Catalog/OpeningHours/Infrastructure/Http/routes.php');
require base_path('src/Catalog/Closures/Infrastructure/Http/routes.php');
require base_path('src/Catalog/Collaborators/Infrastructure/Http/routes.php');
require base_path('src/Catalog/Absences/Infrastructure/Http/routes.php');
require base_path('src/Catalog/Invitations/Infrastructure/Http/routes.php');
require base_path('src/Catalog/RentInstallments/Infrastructure/Http/routes.php');
require base_path('src/Availability/Slots/Infrastructure/Http/routes.php');
require base_path('src/Reservations/AssistedClients/Infrastructure/Http/routes.php');
require base_path('src/Reservations/Reservations/Infrastructure/Http/routes.php');
require base_path('src/Payments/Payments/Infrastructure/Http/routes.php');
require base_path('src/Payments/Income/Infrastructure/Http/routes.php');
require base_path('src/Vouchers/VoucherDefinitions/Infrastructure/Http/routes.php');
require base_path('src/Vouchers/PurchasedVouchers/Infrastructure/Http/routes.php');
require base_path('src/Waitlist/Entries/Infrastructure/Http/routes.php');
require base_path('src/Waitlist/Offers/Infrastructure/Http/routes.php');
require base_path('src/Notifications/LiveUpdates/Infrastructure/Http/routes.php');
