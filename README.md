# iFind QCU (testing build)

Front end with sample accounts, items, and claims so every screen can be tried.

## Run
Open the folder in VS Code and use Live Server on `index.html`,
or run `python -m http.server` in this folder and open http://localhost:8000.

## Sample accounts
Pick one on the sign-in page.

| Account | Role |
|---|---|
| Juan Dela Cruz, Ana Reyes | Student |
| Ramon Villanueva, Liza Mendoza | Custodian |
| Jose Bautista | Security Guard |
| Carla Garcia | Administrator |

Disposal needs two different custodians, so sign in as Ramon, approve, then sign in as Liza.

## Notes
- Sample data lives in `js/demo-data.js`. Data resets when the page reloads.
- "Testing tools" in the sidebar can simulate going offline.
