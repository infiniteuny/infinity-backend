# [1.16.0](https://github.com/infiniteuny/infinity-backend/compare/v1.15.0...v1.16.0) (2026-11-29)



# 1.16.0-beta.3 (2026-11-28)


### Bug Fixes

* **controller:** Inline and optimize nested user permission query with entitlement hydration ([e7ce856](https://github.com/infiniteuny/infinity-backend/commit/e7ce856adb2a2ffc3ca2f313d70abd6c5c940a32))



# 1.16.0-beta.2 (2026-11-28)


### Bug Fixes

* **achievement:** Precompute overflow-safe points, cascade user leaderboards, and sync active years ([402ab6c](https://github.com/infiniteuny/infinity-backend/commit/402ab6c5f5646b45aa3ae5fccf4721fb252e1901))
* **auth:** Resolve semi_public_guard in ConfigController and check Auth::hasUser in redacting resources ([ad5a6c8](https://github.com/infiniteuny/infinity-backend/commit/ad5a6c8c75fab7d43c2eddc2dfd1ab3b30c60616))
* **ci:** Add test workflow, harden release semver handling, and fix Scribe FormRequest extraction ([2b1e5a3](https://github.com/infiniteuny/infinity-backend/commit/2b1e5a3792d29116b946e59309114f6a12c87c49))
* **config:** Disable CORS credentials support for wildcard origins ([4dfec52](https://github.com/infiniteuny/infinity-backend/commit/4dfec5293c08c119e80fb65444a71366e86d775e))
* **config:** Fix database replica host fallback, PHP 8.5 SSL constant, default broadcaster, and env template ([80698f1](https://github.com/infiniteuny/infinity-backend/commit/80698f1f24fa4058a3d63be2ed6dbe5bcca5dd8f))
* **config:** Match root API and docs routes in CORS config ([bd8c9bb](https://github.com/infiniteuny/infinity-backend/commit/bd8c9bbd77fc0b96d46a695fe11f9add1419fd07))
* **controller:** Check hasFile for nullable animation upload on member creation ([cc1e962](https://github.com/infiniteuny/infinity-backend/commit/cc1e9621a0b03941f1b082d8dca95e8533ae82f2))
* **controller:** Clean up SSO groups, Outline groups, and member blobs on core team and CG admin deletion ([85cfb1d](https://github.com/infiniteuny/infinity-backend/commit/85cfb1df65c3c3325827010168b038f84d76ab28))
* **controller:** Coalesce and cast user links as JSON object instead of array ([4baab8a](https://github.com/infiniteuny/infinity-backend/commit/4baab8a87993cb078829e26f27448923ec005e29))
* **controller:** Defer blob deletion until after database commit and roll back failed uploads ([7a6251d](https://github.com/infiniteuny/infinity-backend/commit/7a6251d7d89edd69fff6fb56a77c9abb8ec314bf))
* **controller:** Fix fund_applications include in TeamController and remove non-existent name field in AchievementController ([610d757](https://github.com/infiniteuny/infinity-backend/commit/610d757235ba2a49ae801a3dbcaab43dbd98e58c))
* **controller:** Fix PostgreSQL leaderboard filters, cursor tie-breaking, and invalid filter handling ([2edf510](https://github.com/infiniteuny/infinity-backend/commit/2edf510471c63ebcf769407704cdc124fda6b466))
* **controller:** Group ownership orWhereHas clauses in team and fund application index queries ([9db886b](https://github.com/infiniteuny/infinity-backend/commit/9db886be0bedca4aa5bedbd98ffc42d0e80dd6fb))
* **controller:** Harden private blob serving ([a9b07f0](https://github.com/infiniteuny/infinity-backend/commit/a9b07f08dc20cfcf25ef90cab314db5c385620b9))
* **controller:** Ignore force_download and name query params in blob signature verification ([2873d25](https://github.com/infiniteuny/infinity-backend/commit/2873d257d2dae4bc9362e650a365d2f4acba2d7c))
* **controller:** Prevent cohort group collisions, lock concurrent team mutations, and return 409 on unique conflicts ([c4cd08d](https://github.com/infiniteuny/infinity-backend/commit/c4cd08d97ff54000281534c286744e49fa318baf))
* **controller:** Restrict unauthenticated RBAC includes and PII queries on user and member endpoints ([53b0ff8](https://github.com/infiniteuny/infinity-backend/commit/53b0ff8fd2b8acb9d65ad88046ebfcaa19898322))
* **controller:** Scope community group admin member lookup, deletion, and cursor sort to pivot row ([f495abb](https://github.com/infiniteuny/infinity-backend/commit/f495abb0b4898e9c8c523929f6d229579b95111e))
* **database:** Add DateOnly cast and make refactoring migration rollbacks safe on populated tables ([36f755c](https://github.com/infiniteuny/infinity-backend/commit/36f755c1ee94d8691c261695cd2d87b8dee68fda))
* **database:** Default database to pgsql, guard fulltext migrations for sqlite, and fix test suite ([018768b](https://github.com/infiniteuny/infinity-backend/commit/018768bf2aaae499bfcd4f6cd973fd592cf555b1))
* **data:** Skip unsynced member IDs and omit read-only pk in Authentik Group DTO ([3f69995](https://github.com/infiniteuny/infinity-backend/commit/3f69995f5100731952f08ce511c218ccb4575ec7))
* **deployment:** Bind Caddy admin API to loopback and remove port 2019 exposure ([da679cb](https://github.com/infiniteuny/infinity-backend/commit/da679cb06e7080428b55ee2dd276a2abfd2e4ebe))
* **deployment:** Harden Docker build exclusions, Octane PHP/Supervisor config, and release SHA pinning ([e0750b9](https://github.com/infiniteuny/infinity-backend/commit/e0750b9eafd7d8426d992447bdbdcc9a4244b493))
* **deployment:** Prepare storage before migrations and preserve cache in start-container ([bc9f614](https://github.com/infiniteuny/infinity-backend/commit/bc9f61445d1dffa9e1b836da58567df42cbf6a15))
* **deployment:** Remove dead Reverb wiring and align stateless Octane config ([6509abc](https://github.com/infiniteuny/infinity-backend/commit/6509abc3b683712b217c3ce17c9a9cf71e05aae9))
* **deployment:** Use idempotent ln -sfn for public storage symlink in start-container ([197a386](https://github.com/infiniteuny/infinity-backend/commit/197a386095a304cf3afb1a45deae22a34ba12821))
* **deps:** update non-major dependencies ([74e011e](https://github.com/infiniteuny/infinity-backend/commit/74e011e362dc194aae7964419575b04af9ff00de))
* Enforce pivot 201 status, clamp per_page, add model casts, and fix utilities and load tests ([03e3941](https://github.com/infiniteuny/infinity-backend/commit/03e3941a90f2a651598ab0fd8f2b1127818c419f))
* **guard:** Harden OIDC and dummy authentication guards ([59e80b3](https://github.com/infiniteuny/infinity-backend/commit/59e80b3a86a62ae594e289710c59844d754d9900))
* **guard:** Harden OIDC header parsing, introspection subject checks, and email binding ([c3f7e37](https://github.com/infiniteuny/infinity-backend/commit/c3f7e37e766918a8e06d5a12d9ce53d2f3731010))
* **guard:** Prevent first-use token creation race condition in OIDC guards ([d54bd65](https://github.com/infiniteuny/infinity-backend/commit/d54bd65b43224702df69970fb0ef28264ad2b4cd))
* **http:** Enforce cursor tie-breakers, sparse field safety, and query parameter sanitization ([18c2404](https://github.com/infiniteuny/infinity-backend/commit/18c24047671b92991480ea93f32d18fc8f5bcb89))
* **job:** Bound WithoutOverlapping lock TTLs, share entity keys, and decouple contention retries ([1c77c08](https://github.com/infiniteuny/infinity-backend/commit/1c77c08654a574408eea860cc1df355de6f6ae37))
* **job:** Collect stale Outline group members across pages before removal ([4449ea8](https://github.com/infiniteuny/infinity-backend/commit/4449ea838a7ad2e67b615916be3240782dc9312f))
* **job:** Harden Outline and Authentik sync edge cases, quiet watermarks, and chain hourly jobs ([0bcb1a0](https://github.com/infiniteuny/infinity-backend/commit/0bcb1a0daa321136cdf4ebb6bd5ef21d2ddc3e9c))
* **job:** Harden SSO and Outline queue locks, membership diffing, timeouts, and sync watermarks ([e2a9e59](https://github.com/infiniteuny/infinity-backend/commit/e2a9e591072054e6d84c481d4f06c48e7f035d50))
* **job:** Preserve Authentik superuser flag, parent groups, and configured group IDs during sync ([c8c7ddd](https://github.com/infiniteuny/infinity-backend/commit/c8c7ddd92424192f192f74adfda24d214dc593c3))
* **job:** Preserve owning group write access and existing groups on Outline collections ([1f8650d](https://github.com/infiniteuny/infinity-backend/commit/1f8650d8319cdfcd36636f1df439c0633e95f7d0))
* **job:** Reconcile multi-year and removed cohort members and seed managed groupsv ([096f76b](https://github.com/infiniteuny/infinity-backend/commit/096f76b8ce622037b17a487526e36eec269ad5f5))
* **job:** Restrict achievement leaderboard sync to accepted achievements inside a transaction ([09cf2ed](https://github.com/infiniteuny/infinity-backend/commit/09cf2ed83d46189431a157267a0f910520652fef))
* **model:** Harden seeders, storage deletion idempotency, RBAC model defaults, and factories ([3166282](https://github.com/infiniteuny/infinity-backend/commit/3166282394b79a46363c947a40d2aaca9d9a2185))
* **models:** Touch previous group when updating user group assignment ([e506af5](https://github.com/infiniteuny/infinity-backend/commit/e506af5ab477f0736b284556525aa255291c3ab3))
* **providers:** Enforce HTTPS URL scheme, add HTTP macro timeouts, and guard Scribe routes ([c7e9937](https://github.com/infiniteuny/infinity-backend/commit/c7e9937dfc8c34510d06713f3242f94e4c800b2c))
* **request:** Add OwnedEntity rule to enforce team ownership and reset status on non-approver edit ([2de3f81](https://github.com/infiniteuny/infinity-backend/commit/2de3f81cc08a6555b72d02a7a89fa429a45e3fb7))
* **request:** Add single-column and composite unique validation across store and update requests ([777b1d3](https://github.com/infiniteuny/infinity-backend/commit/777b1d3b09e0b574ca9ee716626f2d6443fcfded))
* **request:** Enforce user ownership via OwnedEntity on team and community group member requests ([ff26e29](https://github.com/infiniteuny/infinity-backend/commit/ff26e2932ef1cf13101446156a72de41c47f451e))
* **request:** Handle nullable and partial date range validation across store and update requests ([aa058d9](https://github.com/infiniteuny/infinity-backend/commit/aa058d963dc3cb8e7f763754ecefc0a1c15eb557))
* **request:** Preserve Scribe OpenAPI schemas and parameter metadata across form requests ([f4bc05b](https://github.com/infiniteuny/infinity-backend/commit/f4bc05b8b210b9ffcb4e234165f4927598f38346))
* **requests:** Enforce PostgreSQL VARCHAR(255) and Authentik username length limits ([312b869](https://github.com/infiniteuny/infinity-backend/commit/312b869287fede6dccfe54eebfa0a4bc5574d4af))
* **requests:** Prevent null boolean coercion, fix user validated signature, and bound core team and CG admin years ([c5332dc](https://github.com/infiniteuny/infinity-backend/commit/c5332dc6789c888874805a4cc1b8131039fba4cc))
* **service:** Configure OIDC clock skew tolerance, HTTP timeouts, and memoization TTL ([9716856](https://github.com/infiniteuny/infinity-backend/commit/97168568111ca4b0c923cacaa5c6714990894377))
* **service:** Delegate PSR-16 cache methods natively and defer OIDC discovery until use ([d377c2a](https://github.com/infiniteuny/infinity-backend/commit/d377c2a5b3118b0c5c912b0cf0d1d5b6bc88e238))
* **service:** Enforce asymmetric JWS algorithms and isolate client secret in OIDC token verification ([679f975](https://github.com/infiniteuny/infinity-backend/commit/679f975ce3f9fa58c6f1f705e694a28d190377f5))
* **service:** Throw on failed Authentik HTTP responses and handle 404 in delete jobs ([1aa50eb](https://github.com/infiniteuny/infinity-backend/commit/1aa50eb3ce3d3f81354d5fd04f5d72db8d17f96d))
* **storage:** Handle corrupted Blob manifests, extensionless uploads, and invalid reregistration dates ([f4f892f](https://github.com/infiniteuny/infinity-backend/commit/f4f892f59418a067b5163068321b3ab51d8db3a8))
* **storage:** Sign relative private blob URLs without doubling APP_URL subpaths ([c88a57f](https://github.com/infiniteuny/infinity-backend/commit/c88a57f3ffe1da727275c8a7f37ad3e4f2bb4cb3))
* **team:** Enforce individual team immutability, leader member sync, and member anti-swap rules ([255d402](https://github.com/infiniteuny/infinity-backend/commit/255d402fcba674eee5a9561d63db1b7d6427872d))
* **test:** Repair model factories, DummyGuard major_id, and k6 teardown order ([82459cc](https://github.com/infiniteuny/infinity-backend/commit/82459cc3cd8df5accadfcc36a5e80f87be183869))
* **user:** Replace stale CompetitionTeamType relations with teams and fix membership date boundaries ([abf02f2](https://github.com/infiniteuny/infinity-backend/commit/abf02f2d8992dcb368d4dedaafa05ed12561ea9d))
* **workflow:** Restrict default GITHUB_TOKEN permissions in release workflow ([a3b63ef](https://github.com/infiniteuny/infinity-backend/commit/a3b63eff6e7d141024cc8e856bf2cfdca56072a5))


### Features

* **docs:** Add ADRs for local blob serving, Istio OIDC headers, and maintenance store ([05bc0dd](https://github.com/infiniteuny/infinity-backend/commit/05bc0dd833e05e9d12f598ef37196f4900d729a2))
* **docs:** Add Authentik SSO, Outline Docs, and group integrations ADRs ([4e3d3a4](https://github.com/infiniteuny/infinity-backend/commit/4e3d3a4acc10e1d2974db5c42682f13a3ded0dc1))
* **docs:** Document nullable blob upload and deletion-by-null semantics ([ebb9766](https://github.com/infiniteuny/infinity-backend/commit/ebb97666ccc787fed1e15a2993b1e547c406ace7))
* **docs:** Document stateless architecture ([b1a15f8](https://github.com/infiniteuny/infinity-backend/commit/b1a15f84dbe066ba9f4788b6a2a6bfb22c543c84))
* **docs:** Document team permissions, leadership transfer, and individual team invariants ([879dce6](https://github.com/infiniteuny/infinity-backend/commit/879dce6de0441e8c89829d213094ddbfca7f2f5a))



# 1.16.0-beta.1 (2026-11-26)


### Bug Fixes

* **config:** Default maintenance cache store to redis ([3285874](https://github.com/infiniteuny/infinity-backend/commit/3285874fb329aa095de66f225c8ca3dda1685cee))
* **controller:** Read validated query params as array keys in blob controller ([8479053](https://github.com/infiniteuny/infinity-backend/commit/847905302ac5f1ce36cdd4e0025c460513e1d9b0))
* **controller:** Remove unused user ID on achievement controller ([a2f84ee](https://github.com/infiniteuny/infinity-backend/commit/a2f84eeee072263e3885ce39f0c5740b4615ac0b))
* **database:** Correct status enum of fund application ([9359f82](https://github.com/infiniteuny/infinity-backend/commit/9359f825420bdd09e2571e1b48d6ff516e4e7823))
* **data:** Refactor SSO service and DTO name to Authentik ([9a871c2](https://github.com/infiniteuny/infinity-backend/commit/9a871c2f143d41bd1c67f878abcd2e1e576a1410))
* **docker:** Add default LOG_LEVEL env in Dockerfile ([59fa898](https://github.com/infiniteuny/infinity-backend/commit/59fa8981cd1fb726efafe58e5ed447281046fce6))
* **docker:** Bind-mount composer binary during dump-autoload instead of copying and removing ([2f00e06](https://github.com/infiniteuny/infinity-backend/commit/2f00e062b7b1a798c44a3d82c9b3156602101508))
* **model:** Disable timestamps on user group and permission pivot models ([97caeb6](https://github.com/infiniteuny/infinity-backend/commit/97caeb682b6b7adf8b40abc4c7a58b2a1f77c97b))
* **repository:** Align storage repository store signature and default visibility ([37d1bfc](https://github.com/infiniteuny/infinity-backend/commit/37d1bfc9040204ff4eca7b0cb78896bf3c19ae6e))


### Features

* **job:** Add Outline group and collection sync jobs for core teams ([303245b](https://github.com/infiniteuny/infinity-backend/commit/303245b071a1b584358dd5355683420368fa90e4))
* **service:** Add Outline integration service ([7d3abc1](https://github.com/infiniteuny/infinity-backend/commit/7d3abc1f47aa1b3f01ea2a64cff85a30f41a21cd))



# [1.15.0](https://github.com/infiniteuny/infinity-backend/compare/v1.14.2...v1.15.0) (2026-11-19)


### Bug Fixes

* **controller:** Add project gallery's created and updated filters ([64ffb7e](https://github.com/infiniteuny/infinity-backend/commit/64ffb7ee8af8be88943aabacae3fde4f5371d512))
* **controller:** Corrent team's fund app include name ([933cab9](https://github.com/infiniteuny/infinity-backend/commit/933cab93eef9ef9c2ba4adaac792872a87970542))



# 1.15.0-beta.2 (2026-11-19)


### Bug Fixes

* **controller:** Move user link body parameters description to controller ([bc75245](https://github.com/infiniteuny/infinity-backend/commit/bc7524507f1ff0f5c03ad7de6b6d6375d8a1f978))
* **factory:** Remove dropped and add missing properties ([cdc42ca](https://github.com/infiniteuny/infinity-backend/commit/cdc42ca192dc49bf50561af2c7f484f137818a69))



# 1.15.0-beta.1 (2026-11-19)


### Bug Fixes

* **controller:** Update user link body params description ([6b14ef6](https://github.com/infiniteuny/infinity-backend/commit/6b14ef625e60e5cdbd1f249e36f66ecd00dae4a9))
* **deps:** update dependency laravel/framework to v13.40.0 [security] ([#288](https://github.com/infiniteuny/infinity-backend/issues/288)) ([d6b8091](https://github.com/infiniteuny/infinity-backend/commit/d6b80917c4ad05af0b0ee44690cfd184d01e9cfc))
* **env:** Add APP_INDIVIDUAL_TEAM_TYPE_ID to env example ([e358836](https://github.com/infiniteuny/infinity-backend/commit/e35883603319a24a507ca8bb0ee27640a65576bf))


### Features

* **controller:** Add query parameters description ([e66d428](https://github.com/infiniteuny/infinity-backend/commit/e66d428401eb3f37f66e3fcde755050e1704ff4c))
* **database:** Drop description column from competitions table ([3138b4a](https://github.com/infiniteuny/infinity-backend/commit/3138b4a0a54e309c25a91e84602d10fdbc4fe6a0))
* **database:** Drop is_personal column from teams table ([7e7ca8a](https://github.com/infiniteuny/infinity-backend/commit/7e7ca8ae06da8d56542385994ff1b9692979b2c3))
* **job:** Add individual teams sync job ([2113c7d](https://github.com/infiniteuny/infinity-backend/commit/2113c7d20da98b9daaeff476ecd5c785788755ab))
* **request:** Add body parameters description ([7548eee](https://github.com/infiniteuny/infinity-backend/commit/7548eee02f1880588da6467d5f95c34f8ee895c9))
* **request:** Prevent create, update, and delete individual team ([1b62c75](https://github.com/infiniteuny/infinity-backend/commit/1b62c759dcc4af8d0523a6378b262ff81bea4a54))



## [1.14.2](https://github.com/infiniteuny/infinity-backend/compare/v1.14.1...v1.14.2) (2026-11-10)


### Bug Fixes

* **controller:** Add Scribe resource annotations to achievement leaderboard controller ([ed10607](https://github.com/infiniteuny/infinity-backend/commit/ed1060701c683b659bd1dc58c5f18d253a6181c9))
* **factory:** Add achievement leaderboard factory definition ([8104aea](https://github.com/infiniteuny/infinity-backend/commit/8104aea740403fa3d215581309ea53106d70bab6))



## [1.14.1](https://github.com/infiniteuny/infinity-backend/compare/v1.14.0...v1.14.1) (2026-11-10)


### Bug Fixes

* **resource:** Add missing achievement leaderboard resource ([fa559a1](https://github.com/infiniteuny/infinity-backend/commit/fa559a1901f06882bcec45fe2746044cef5cf449))



# [1.14.0](https://github.com/infiniteuny/infinity-backend/compare/v1.13.3...v1.14.0) (2026-10-31)


### Bug Fixes

* **deps:** update dependency league/flysystem-aws-s3-v3 to v3.35.3 ([#248](https://github.com/infiniteuny/infinity-backend/issues/248)) ([8af2fc7](https://github.com/infiniteuny/infinity-backend/commit/8af2fc75eba6b7e07604338f13843d62d5f5c114))
* **deps:** update non-major dependencies ([75e096c](https://github.com/infiniteuny/infinity-backend/commit/75e096ce56ccc70a07103ad87e2f33137bec37f7))
* **deps:** update non-major dependencies ([#233](https://github.com/infiniteuny/infinity-backend/issues/233)) ([961e7c2](https://github.com/infiniteuny/infinity-backend/commit/961e7c2632b688195e3ad9cdd9398cb7be74d688))
* **deps:** update non-major dependencies ([#237](https://github.com/infiniteuny/infinity-backend/issues/237)) ([d99f880](https://github.com/infiniteuny/infinity-backend/commit/d99f8806b273408c97a05c76b22102745a19a91e))
* **deps:** update non-major dependencies ([#241](https://github.com/infiniteuny/infinity-backend/issues/241)) ([f570173](https://github.com/infiniteuny/infinity-backend/commit/f570173825df2d377b9aac2e44634b3ef53aa388))
* **deps:** update non-major dependencies ([#246](https://github.com/infiniteuny/infinity-backend/issues/246)) ([2047f9e](https://github.com/infiniteuny/infinity-backend/commit/2047f9e4368f2569b0b4e2d0429237107d10e053))
* **deps:** update non-major dependencies ([#250](https://github.com/infiniteuny/infinity-backend/issues/250)) ([212109c](https://github.com/infiniteuny/infinity-backend/commit/212109cc9b3b66387d4172dbfc4c079f2d91a8f2))
* **deps:** update non-major dependencies ([#255](https://github.com/infiniteuny/infinity-backend/issues/255)) ([3b4ca63](https://github.com/infiniteuny/infinity-backend/commit/3b4ca630402ab43c7f5946b893e0b93709709bca))
* **deps:** update non-major dependencies ([#259](https://github.com/infiniteuny/infinity-backend/issues/259)) ([355cd80](https://github.com/infiniteuny/infinity-backend/commit/355cd8067f138ff89e58e9523510cc263e2bae9d))
* **deps:** update non-major dependencies ([#267](https://github.com/infiniteuny/infinity-backend/issues/267)) ([bffabab](https://github.com/infiniteuny/infinity-backend/commit/bffababf806dca516715c620aab42a8e1c72c5a4))
* **deps:** update non-major dependencies ([#274](https://github.com/infiniteuny/infinity-backend/issues/274)) ([fb5a101](https://github.com/infiniteuny/infinity-backend/commit/fb5a101e32f53f61d3fe0c47f99aca4d21de85a2))
* **job:** Add internal SSO parent group for member ([bf21946](https://github.com/infiniteuny/infinity-backend/commit/bf2194618f0c306f7ef29eba5ecd905eadf15e62))
* **job:** Do not touch core team and CG admin group on every sync ([08498ca](https://github.com/infiniteuny/infinity-backend/commit/08498ca0b137b5929f623e8dbcafb0b7a8a0b112))
* **job:** Set path and type for create SSO user when already exists ([4e4b6a5](https://github.com/infiniteuny/infinity-backend/commit/4e4b6a52b229d1c6fec91f9d9ba0b34e1030cf52))
* **job:** Typo on ex core team SSO parent group config name ([18fcb30](https://github.com/infiniteuny/infinity-backend/commit/18fcb30da43fc086af44d9592ceebb46d60f1cc4))
* Update readme ([e5abc7c](https://github.com/infiniteuny/infinity-backend/commit/e5abc7c6cb989000f38ee6a22de802015e56b6b1))


### Features

* Switch to trunk-based development ([d89c108](https://github.com/infiniteuny/infinity-backend/commit/d89c10873487102b42805e3166949f22532ee200))



