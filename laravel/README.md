# Laravel adapter

These files are the Laravel counterpart to the runnable PHP application at the project root. Copy the middleware, controllers, model, routes, and Blade views into a Laravel application and point its MySQL connection at the XAMPP `wayfare` database.

For Laravel 11, register the role alias in `bootstrap/app.php`:

```php
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Foundation\Configuration\Middleware;

->withMiddleware(function (Middleware $middleware): void {
    $middleware->alias(['role' => RoleMiddleware::class]);
})
```

For Laravel 10 and earlier, add `role => App\Http\Middleware\RoleMiddleware::class` to `$middlewareAliases` in `app/Http/Kernel.php`. Ensure the `users` table uses the columns in `../database/database.sql`, then copy the Blade files into `resources/views`. Root application assets (such as the WayFare logo) belong in Laravel's `public` directory.
