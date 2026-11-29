# Frontend

React and JavaScript application initialized with Vite. See the [root README](../README.md) for tool setup, the PHP server command, project structure and conversation history.

After starting PHP and making Node.js available in your terminal, run from this directory:

```powershell
npm.cmd ci
npm.cmd run dev
```

The homepage is at http://127.0.0.1:5173, the catalog at http://127.0.0.1:5173/store and product details at `/products/{id}`. Vite forwards `/api` requests to PHP at http://127.0.0.1:8000. See the [frontend guide](../docs/frontend.md), [Store guide](../docs/store.md) and [Product Details guide](../docs/product.md). Seller controls add offers to the shared cart; signed-in users can complete simulated checkout and retrieve their purchased demo keys from order history. See [authentication](../docs/auth.md), [cart](../docs/cart.md) and [checkout](../docs/checkout.md).

Use `npm.cmd run lint` to check JavaScript/JSX and `npm.cmd run build` to generate `dist/`. On other operating systems, use `npm` instead of `npm.cmd`.
