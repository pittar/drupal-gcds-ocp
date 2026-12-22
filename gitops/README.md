# GitOps CI/CD for Drupal 11 + GCDS Developer Portal

Declarative OpenShift GitOps (Argo CD), OpenShift Pipelines (Tekton `v1`), and External Secrets Operator (`v1`) manifests for building and pushing the Drupal 11 + GCDS External API Developer Portal container image.

## Architecture Summary

| Component | Value |
| --- | --- |
| **Build Namespace** | `drupal-gcds-cicd` |
| **Pipeline** | `drupal-gcds-build` (`tekton.dev/v1`, Cluster Resolver `git-clone` + `buildah` from `openshift-pipelines`) |
| **Containerfile** | `./Containerfile` (repository root) |
| **Base Image** | Red Hat Hardened Images (`registry.access.redhat.com/hi/php:8.5-fpm` + `hi/php:8.5-fpm-builder` with hardened Hummingbird RPMs) |
| **Target Image** | `quay.io/pittar-rhdh/drupal-gcds-devportal:latest` |
| **Registry Auth** | `ExternalSecret` `quay-io-credentials` (`external-secrets.io/v1`) from `ClusterSecretStore/doppler` key `QUAYIO_DOCKERCFG` -> `kubernetes.io/dockerconfigjson` Secret |

## Directory Layout

```text
gitops/
├── README.md
├── argocd/
│   └── drupal-gcds-cicd-app.yaml   # OpenShift GitOps Application pointing at gitops/cicd
└── cicd/
    ├── kustomization.yaml          # Kustomize entrypoint synced by Argo CD
    ├── namespace.yaml              # Namespace: drupal-gcds-cicd
    ├── externalsecret-quay.yaml    # ExternalSecret -> quay-io-credentials (dockerconfigjson)
    ├── pipeline.yaml               # Tekton v1 Pipeline (git-clone -> buildah)
    └── pipelinerun.yaml            # Standalone PipelineRun template (not managed by Argo CD)
```

## Prerequisites

1. **OpenShift Pipelines Operator** installed (`git-clone` and `buildah` Tasks available in `openshift-pipelines` via the Tekton `cluster` resolver, and automatic `pipeline` ServiceAccount provisioning enabled).
2. **External Secrets Operator** installed with a healthy `ClusterSecretStore` named `doppler` containing key `QUAYIO_DOCKERCFG` (raw JSON or base64-encoded `.dockerconfigjson` with push access to `quay.io/pittar-rhdh/drupal-gcds-devportal`).
3. **OpenShift GitOps (Argo CD)** installed in `openshift-gitops` (or apply directly with `oc apply -k`).

## Deploy via OpenShift GitOps (Argo CD)

Push this branch to GitHub (`https://github.com/pittar/drupal-gcds-ocp.git`), then register the Argo CD `Application`:

```bash
oc apply -f gitops/argocd/drupal-gcds-cicd-app.yaml
```

Alternatively, apply the Kustomize bundle directly without Argo CD:

```bash
oc apply -k gitops/cicd
```

Verify the namespace, synced Quay credentials, and Pipeline:

```bash
oc -n drupal-gcds-cicd get externalsecret quay-io-credentials
oc -n drupal-gcds-cicd get secret quay-io-credentials -o jsonpath='{.type}{"\n"}'
oc -n drupal-gcds-cicd get pipeline drupal-gcds-build
```

## Trigger a Build

### Option 1: Using the included `PipelineRun` template

```bash
oc create -f gitops/cicd/pipelinerun.yaml
```

### Option 2: Using the Tekton CLI (`tkn`)

If you prefer `tkn` with a pre-existing PVC (or override params like `git-revision` / `image-name`):

```bash
tkn -n drupal-gcds-cicd pipeline start drupal-gcds-build \
  --serviceaccount=pipeline \
  --use-param-defaults \
  --param git-revision=main \
  --workspace name=shared-workspace,volumeClaimTemplateFile=<(printf 'spec:\n  accessModes: [ReadWriteOnce]\n  resources:\n    requests:\n      storage: 2Gi\n') \
  --workspace name=dockerconfig,secret=quay-io-credentials \
  --showlog
```

Or simply follow logs of the run created via `oc create -f gitops/cicd/pipelinerun.yaml`:

```bash
tkn -n drupal-gcds-cicd pipelinerun logs --last -f
```
