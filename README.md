# Network Intrusion Detection (PHP API + Python model + Next.js UI)

```
backend/     PHP 8.3 REST API: register/login, predict, history   -> .github/workflows/backend-ci.yml
frontend/    Next.js 14 + TypeScript UI                            -> .github/workflows/frontend-ci.yml
inference/   Python (FastAPI) service that loads the model         -> tested by the integration workflow
model/       model_bundle.joblib (Random Forest, UNSW-NB15)
tests/       e2e.sh (curl + jq)                                    -> .github/workflows/integration-e2e.yml
compose.yaml, .env.example, VERSION
```

How it fits together:
```
Browser (Next.js :3000) --HTTP/CORS--> PHP API (:8080) --HTTP--> Python model service (private)
```

## Run everything
```bash
cp .env.example .env
docker compose up -d --build
# UI: http://localhost:3000    API: http://localhost:8080/api/health
bash tests/e2e.sh        # run the E2E checks (needs curl + jq)
docker compose down -v
```

## API
| Method | Path | Auth |
|---|---|---|
| GET | /api/health (API + model status) | - |
| POST | /api/register `{email,password}` | - |
| POST | /api/login `{email,password}` -> `{token}` | - |
| POST | /api/predict (one flow; `proto` and `state` required, other features numeric, missing = 0) | Bearer token |
| GET | /api/history | Bearer token |
| GET | /api/history/{id} | Bearer token |

## Workflows (failure isolation)
- **Backend CI**: runs only when `backend/**` changes. **Frontend CI**: only when `frontend/**` changes. Separate workflows, so one failing never marks the other.
- **Integration E2E**: starts all 3 containers, runs `tests/e2e.sh`. The `deploy` job has `needs: e2e`, so any failed assertion blocks it.

## Branching
`main` (production) <- `develop` <- `feature/*`
```bash
git init -b main && git add . && git commit -m "Initial commit"
git branch develop && git checkout -b feature/example develop
```

## One-time setup
- Run `composer install` in `backend/` and commit the generated `composer.lock`.
- `model/model_bundle.joblib` is about 94 MB: under GitHub's 100 MB limit, but over the 50 MB warning (consider Git LFS).

## Image tags
Images are built as `ids-backend:1.0.0`, `ids-frontend:1.0.0`, `ids-inference:1.0.0` (from `VERSION`). On `main`, the deploy job pushes `vX.Y.Z` and `latest` tags to GHCR. Bump `VERSION` to release.

## Deploy on AWS EC2 (Module 4)
```bash
# on the EC2 instance (Ubuntu), after cloning the repo
bash scripts/ec2-setup.sh        # swap + Docker + Ansible; then log out and back in
cp .env.example .env             # then edit these three lines, using the instance's public IP:
#   FRONTEND_PORT=80
#   NEXT_PUBLIC_API_URL=http://<EC2_PUBLIC_IP>:8080
#   CORS_ORIGIN=http://<EC2_PUBLIC_IP>
docker compose up -d --build
```
Security group inbound rules: 22 (your IP only), 80 (anywhere), 8080 (anywhere).

## Ansible monitoring tools (Module 5)
Run on the EC2 instance while the containers are up:
```bash
cd ansible
ansible-playbook install_monitoring.yml     # 1st run: changed; 2nd run: changed=0 (idempotent)
```
