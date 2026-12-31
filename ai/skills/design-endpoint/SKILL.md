---
name: design-endpoint
description: "Chooses the address, the method, the status and the access of an endpoint, as REST and the RFCs ask. Use it each time a route is added or changed."
---

# Design an endpoint

The address that the person or their developer gives always wins. Without one:

| The person says | Write in `EntryPoints/OrderRoutes.php` |
| --- | --- |
| Create a thing | `Route::post('/v1/orders', PlaceOrder::class, 201);` The answer is the whole thing. |
| Do something to it: cancel, ship, pay | `Route::post('/v1/orders/{orderId}/cancel', CancelOrder::class);` The answer is the thing as it is now, 200. |
| See one, see a list | `Route::get('/v1/orders/{orderId}', OrderQueries::class, 'getOrder');` |
| Look for a personal thing, such as an e-mail | `Route::search('/v1/customers', CustomerQueries::class, 'searchCustomers');` It is never in the address: addresses are written in logs. |
| Correct some fields | `Route::patch('/v1/products/{productId}', CorrectProduct::class);` |
| Remove for good | `Route::delete('/v1/products/{productId}', RemoveProduct::class);` The answer is empty, 204. |

- **Address**: plural nouns in kebab-case, `/v1/shipping-addresses`. The method says get, create, update or delete, never the address. One thing inside another at most, then a gesture: `/v1/invoices/{invoiceId}/installments/{installmentId}/pay`. No slash at the end.
- **Gesture**: when a rule decides, a verb of the business, `/cancel`. Never a field `status` that the caller writes.
- **`PATCH` and `DELETE`** compare versions, so that two people do not erase each other. The view then has a field `public int $version`, and the routes that show the thing say `->etag('version')`. An action and a view never know a header.
- **Access**: signed in without a word. `->guard(TeamOnly::class)` for a role, `->public()` for everybody. With several guards, all of them must say yes. `->accepts(ApiKeys::class)` lets a program in too: the skill `choose-authentication`. An address that opens a session is public and says which field names the person: `->limitSignInAttempts('email')`.
- **How often**: the core already limits each user. Add `->limit('10 per hour')` where one request costs money, sends a message or tests a secret. `per: 'phone'` counts per number that is sent, `per: ['email', 'ip']` per pair.
- **Published**: an address that an application already uses does not change its meaning, lose a field or ask for a new one. Add an optional field, or open `/v2`.

The core writes alone, and you never write: `Location`, 400, 401, 403, 404, 405, 406, 409, 412, 413, 415, 422, 428, 429, the pages of a list, and the documentation.

Then test who can call it: the skill `add-action`, part 3.
