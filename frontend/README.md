# Frontend

React and JavaScript application initialized with Vite. See the [root README](../README.md) for tool setup, the PHP server command, project structure and conversation history.

After starting PHP and making Node.js available in your terminal, run from this directory:

```powershell
npm.cmd ci
npm.cmd run dev
```

The homepage is at http://127.0.0.1:5173 and the catalog at http://127.0.0.1:5173/store. Vite forwards `/api` requests to PHP at http://127.0.0.1:8000. Banners, Best Sellers and Deals each load independently. The [frontend guide](../docs/frontend.md) describes the layout; the [Store guide](../docs/store.md) explains URL state, filters, sorting, pagination and fuzzy search. Product details, accounts, cart and checkout remain placeholders.

Use `npm.cmd run lint` to check JavaScript/JSX and `npm.cmd run build` to generate `dist/`. On other operating systems, use `npm` instead of `npm.cmd`.
