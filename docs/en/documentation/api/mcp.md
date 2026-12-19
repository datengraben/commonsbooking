# Abilities / MCP (AI assistants)

Since 2.11 (experimental)

From WordPress 6.9 on, CommonsBooking registers its data as **abilities** with the
[WordPress Abilities API](https://developer.wordpress.org/apis/abilities-api/).
With the [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter) installed,
these abilities are offered as tools to AI assistants (MCP clients such as Claude).

On WordPress versions before 6.9 nothing is registered.

## Available abilities

All abilities are read-only. Bookings can not be created or cancelled through them.

| Ability | Input | Access |
|---|---|---|
| `commonsbooking/list-items` | `bookable_only` (bool, default `true`) | any authenticated MCP client |
| `commonsbooking/list-locations` | `bookable_only` (bool, default `true`) | any authenticated MCP client |
| `commonsbooking/get-availability` | `item_id` (int, optional), `days` (1–31, default 14) | any authenticated MCP client |
| `commonsbooking/list-my-bookings` | `include_past` (bool, default `false`) | logged-in user, own bookings only |

`list-locations` returns stored coordinates only; it does not geocode addresses.

## Setup

1. Use WordPress 6.9 or later.
2. Install and activate the [MCP Adapter](https://github.com/WordPress/mcp-adapter) plugin.
3. Create an application password for the WordPress user the assistant acts as
   (Users → Profile → Application Passwords).
4. Connect your MCP client to the adapter's default server, for example with
   `@automattic/mcp-wordpress-remote`, using that user and application password.

## Disabling

```php
add_filter( 'commonsbooking_abilities_enabled', '__return_false' );
```
