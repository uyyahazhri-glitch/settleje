SettleJe - Runner Management update (changed/new files only)
NEW:      admin/runners/index.php, view.php, edit.php, update_status.php ; includes/runner_admin.php
MODIFIED: includes/admin_layout.php  (1 line: Runner Management sidebar link href)
          assets/css/admin.css       (2 lines: .status-online / .status-offline badge colours)
          assets/js/admin.js         (modal wording reads data-noun="runner")
ALSO INCLUDED (previous Customer fix, required because runner pages reuse customer_admin.php):
          admin/customers/index.php, view.php, edit.php, includes/customer_admin.php
No database change. Do NOT import or overwrite the database.
