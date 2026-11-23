# iFind QCU (testing build)

Front end with sample accounts, items, and claims so every screen can be tried.

## Run
In this folder, run `npm start` and open http://localhost:8000. It needs only Node.js, with nothing to install.
Set `PORT` to use another port. You can also use VS Code's Live Server on `index.html`.

## Sample accounts
Pick one on the sign-in page.

| Account | Role |
|---|---|
| Ryan Laxamana | Student |
| Kasther Troi Segarra | Custodian |
| Christien Jimenez | Custodian |
| Loa Candaza | Student |
| Jellica Fontanilla | Security Guard |
| Reese Labuni | Administrator |

Disposal needs two different custodians, so sign in as Kasther Troi Segarra, approve, then switch to Christien Jimenez.

## Notes
- Sample data lives in `js/demo-data.js`. Data resets when the page reloads.
- "Testing tools" in the sidebar has "Pretend I'm offline" and "Check permissions" (tries every blocked action as the wrong role and lists what passed or failed). The "Switch demo account" button sits just below it in the sidebar. Switching never reloads the page, so data is kept.
