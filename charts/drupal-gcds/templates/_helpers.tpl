{{/*
Expand the name of the chart.
*/}}
{{- define "drupal-gcds.name" -}}
{{- default .Chart.Name .Values.nameOverride | trunc 63 | trimSuffix "-" }}
{{- end }}

{{/*
Create a default fully qualified app name.
*/}}
{{- define "drupal-gcds.fullname" -}}
{{- if .Values.fullnameOverride }}
{{- .Values.fullnameOverride | trunc 63 | trimSuffix "-" }}
{{- else }}
{{- $name := default .Chart.Name .Values.nameOverride }}
{{- if contains $name .Release.Name }}
{{- .Release.Name | trunc 63 | trimSuffix "-" }}
{{- else }}
{{- printf "%s-%s" .Release.Name $name | trunc 63 | trimSuffix "-" }}
{{- end }}
{{- end }}
{{- end }}

{{/*
Target namespace (defaults to .Values.namespace = "rhcl-portal", falling back to .Release.Namespace).
*/}}
{{- define "drupal-gcds.namespace" -}}
{{- default .Release.Namespace .Values.namespace }}
{{- end }}

{{/*
Create chart name and version as used by the chart label.
*/}}
{{- define "drupal-gcds.chart" -}}
{{- printf "%s-%s" .Chart.Name .Chart.Version | replace "+" "_" | trunc 63 | trimSuffix "-" }}
{{- end }}

{{/*
Common labels.
*/}}
{{- define "drupal-gcds.labels" -}}
helm.sh/chart: {{ include "drupal-gcds.chart" . }}
{{ include "drupal-gcds.selectorLabels" . }}
{{- if .Chart.AppVersion }}
app.kubernetes.io/version: {{ .Chart.AppVersion | quote }}
{{- end }}
app.kubernetes.io/managed-by: {{ .Release.Service }}
app.kubernetes.io/part-of: drupal-gcds-devportal
{{- end }}

{{/*
Selector labels for Drupal pods.
*/}}
{{- define "drupal-gcds.selectorLabels" -}}
app.kubernetes.io/name: {{ include "drupal-gcds.name" . }}
app.kubernetes.io/instance: {{ .Release.Name }}
app.kubernetes.io/component: web
{{- end }}

{{/*
Selector labels for built-in database pods (PostgreSQL or MariaDB).
*/}}
{{- define "drupal-gcds.dbSelectorLabels" -}}
app.kubernetes.io/name: {{ include "drupal-gcds.name" . }}
app.kubernetes.io/instance: {{ .Release.Name }}
app.kubernetes.io/component: database
{{- end }}

{{/*
ServiceAccount name.
*/}}
{{- define "drupal-gcds.serviceAccountName" -}}
{{- if .Values.serviceAccount.create }}
{{- default (include "drupal-gcds.fullname" .) .Values.serviceAccount.name }}
{{- else }}
{{- default "default" .Values.serviceAccount.name }}
{{- end }}
{{- end }}

{{/*
Runtime application Secret name.
*/}}
{{- define "drupal-gcds.appSecretName" -}}
{{- if .Values.externalSecrets.app.enabled }}
{{- default (printf "%s-secrets" (include "drupal-gcds.fullname" .)) .Values.externalSecrets.app.name }}
{{- else if .Values.secrets.existingSecret }}
{{- .Values.secrets.existingSecret }}
{{- else }}
{{- printf "%s-secrets" (include "drupal-gcds.fullname" .) }}
{{- end }}
{{- end }}

{{/*
RHCL Portal Provisioning Bridge token Secret name.
Uses the dedicated ESO-managed Secret when externalSecrets.rhclBridge.enabled=true,
otherwise falls back to the main application Secret.
*/}}
{{- define "drupal-gcds.rhclBridgeSecretName" -}}
{{- if .Values.externalSecrets.rhclBridge.enabled }}
{{- default (printf "%s-rhcl-bridge" (include "drupal-gcds.fullname" .)) .Values.externalSecrets.rhclBridge.name }}
{{- else }}
{{- include "drupal-gcds.appSecretName" . }}
{{- end }}
{{- end }}

{{/*
Keycloak OIDC client secret name.
Uses the dedicated ESO-managed Secret when externalSecrets.keycloak.enabled=true,
otherwise falls back to the main application Secret.
*/}}
{{- define "drupal-gcds.keycloakSecretName" -}}
{{- if .Values.externalSecrets.keycloak.enabled }}
{{- default (printf "%s-keycloak" (include "drupal-gcds.fullname" .)) .Values.externalSecrets.keycloak.name }}
{{- else }}
{{- include "drupal-gcds.appSecretName" . }}
{{- end }}
{{- end }}

{{/*
Database driver, host, port, name, and user helpers.
Priority: postgresql.enabled > mariadb.enabled > externalDatabase.
*/}}
{{- define "drupal-gcds.dbDriver" -}}
{{- if .Values.postgresql.enabled -}}
pgsql
{{- else if .Values.mariadb.enabled -}}
mysql
{{- else -}}
{{ .Values.externalDatabase.driver | default "pgsql" }}
{{- end -}}
{{- end }}

{{- define "drupal-gcds.dbHost" -}}
{{- if .Values.postgresql.enabled }}
{{- printf "%s-postgresql" (include "drupal-gcds.fullname" .) }}
{{- else if .Values.mariadb.enabled }}
{{- printf "%s-mariadb" (include "drupal-gcds.fullname" .) }}
{{- else }}
{{- required "externalDatabase.host is required when both postgresql.enabled and mariadb.enabled are false" .Values.externalDatabase.host }}
{{- end }}
{{- end }}

{{- define "drupal-gcds.dbPort" -}}
{{- if .Values.postgresql.enabled -}}
5432
{{- else if .Values.mariadb.enabled -}}
3306
{{- else -}}
{{ .Values.externalDatabase.port | default (ternary "5432" "3306" (eq (include "drupal-gcds.dbDriver" .) "pgsql")) }}
{{- end -}}
{{- end }}

{{- define "drupal-gcds.dbName" -}}
{{- if .Values.postgresql.enabled -}}
{{ .Values.postgresql.database }}
{{- else if .Values.mariadb.enabled -}}
{{ .Values.mariadb.database }}
{{- else -}}
{{ .Values.externalDatabase.database }}
{{- end -}}
{{- end }}

{{- define "drupal-gcds.dbUser" -}}
{{- if .Values.postgresql.enabled -}}
{{ .Values.postgresql.user }}
{{- else if .Values.mariadb.enabled -}}
{{ .Values.mariadb.user }}
{{- else -}}
{{ .Values.externalDatabase.user }}
{{- end -}}
{{- end }}

{{/*
Files PVC name.
*/}}
{{- define "drupal-gcds.filesClaimName" -}}
{{- if .Values.persistence.files.existingClaim }}
{{- .Values.persistence.files.existingClaim }}
{{- else }}
{{- printf "%s-files" (include "drupal-gcds.fullname" .) }}
{{- end }}
{{- end }}

{{/*
Private files PVC name.
*/}}
{{- define "drupal-gcds.privateClaimName" -}}
{{- if .Values.persistence.private.existingClaim }}
{{- .Values.persistence.private.existingClaim }}
{{- else }}
{{- printf "%s-private" (include "drupal-gcds.fullname" .) }}
{{- end }}
{{- end }}

{{/*
Shared Drupal environment variables (used by main container, bootstrap initContainer, and cronJob).
*/}}
{{- define "drupal-gcds.env" -}}
- name: DB_DRIVER
  value: {{ include "drupal-gcds.dbDriver" . | quote }}
- name: DB_HOST
  value: {{ include "drupal-gcds.dbHost" . | quote }}
- name: DB_PORT
  value: {{ include "drupal-gcds.dbPort" . | quote }}
- name: DB_NAME
  value: {{ include "drupal-gcds.dbName" . | quote }}
- name: DB_USER
  value: {{ include "drupal-gcds.dbUser" . | quote }}
- name: DB_PASS
  valueFrom:
    secretKeyRef:
      name: {{ include "drupal-gcds.appSecretName" . }}
      key: DB_PASS
- name: DRUPAL_HASH_SALT
  valueFrom:
    secretKeyRef:
      name: {{ include "drupal-gcds.appSecretName" . }}
      key: DRUPAL_HASH_SALT
- name: DRUPAL_TEMP_PATH
  value: {{ .Values.drupal.tempPath | quote }}
- name: DRUPAL_REVERSE_PROXY
  value: {{ ternary "1" "0" .Values.drupal.reverseProxy | quote }}
{{- if .Values.drupal.trustedHosts }}
- name: DRUPAL_TRUSTED_HOSTS
  value: {{ .Values.drupal.trustedHosts | quote }}
{{- end }}
{{- if .Values.keycloak.baseUrl }}
- name: KEYCLOAK_ENABLED
  value: {{ ternary "1" "0" .Values.keycloak.enabled | quote }}
- name: KEYCLOAK_BASE_URL
  value: {{ .Values.keycloak.baseUrl | quote }}
- name: KEYCLOAK_REALM
  value: {{ .Values.keycloak.realm | quote }}
- name: KEYCLOAK_CLIENT_ID
  value: {{ .Values.keycloak.clientId | quote }}
- name: KEYCLOAK_CLIENT_SECRET
  valueFrom:
    secretKeyRef:
      name: {{ include "drupal-gcds.keycloakSecretName" . }}
      key: KEYCLOAK_CLIENT_SECRET
      optional: {{ not .Values.externalSecrets.keycloak.enabled }}
- name: KEYCLOAK_TLS_VERIFY
  value: {{ ternary "1" "0" .Values.keycloak.tlsVerify | quote }}
{{- if .Values.keycloak.prompt }}
- name: KEYCLOAK_PROMPT
  value: {{ .Values.keycloak.prompt | quote }}
{{- end }}
{{- end }}
{{- if .Values.rhclBridge.url }}
- name: RHCL_BRIDGE_URL
  value: {{ .Values.rhclBridge.url | quote }}
- name: RHCL_PORTAL_MODE
  value: {{ .Values.rhclBridge.mode | quote }}
- name: RHCL_BRIDGE_TIMEOUT
  value: {{ .Values.rhclBridge.timeout | quote }}
- name: RHCL_BRIDGE_TOKEN
  valueFrom:
    secretKeyRef:
      name: {{ include "drupal-gcds.rhclBridgeSecretName" . }}
      key: RHCL_BRIDGE_TOKEN
      optional: {{ not .Values.externalSecrets.rhclBridge.enabled }}
{{- end }}
{{- with .Values.extraEnv }}
{{- toYaml . | nindent 0 }}
{{- end }}
{{- end }}
