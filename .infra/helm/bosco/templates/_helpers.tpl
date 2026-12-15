{{- define "bosco.labels" -}}
app.kubernetes.io/name: bosco
app.kubernetes.io/instance: {{ .Release.Name }}
app.kubernetes.io/version: {{ .Values.image.tag | quote }}
app.kubernetes.io/managed-by: {{ .Release.Service }}
helm.sh/chart: {{ printf "%s-%s" .Chart.Name .Chart.Version }}
{{- end }}

{{- define "bosco.selectorLabels" -}}
app.kubernetes.io/name: bosco
app.kubernetes.io/component: {{ . }}
{{- end }}

{{/* Fully qualified: the container runtime of OKE rejects short names. The package is public: no pull secret. */}}
{{- define "bosco.image" -}}
ghcr.io/cdv-ardennes/bosco:{{ required "image.tag is required (sha-<commit>)" .Values.image.tag }}
{{- end }}

{{/*
The environment of every container that runs the app. CloudNativePG writes the credentials of the owner in the Secret
bosco-db-app. Its "uri" is URL-encoded and has no query string. Kubernetes expands $(CNPG_APP_URI) only from a variable
declared earlier in the same list: keep the order.
*/}}
{{- define "bosco.env" -}}
- name: CNPG_APP_URI
  valueFrom:
    secretKeyRef:
      name: bosco-db-app
      key: uri
- name: DATABASE_URL
  value: "$(CNPG_APP_URI)?serverVersion=18&charset=utf8"
{{- end }}

{{- define "bosco.envFrom" -}}
envFrom:
  - configMapRef:
      name: bosco-config
  - secretRef:
      name: bosco
{{- end }}

{{/* The image gives www-data the uid 1000 (EXTERNAL_USER_ID of the CI build). */}}
{{- define "bosco.podSecurityContext" -}}
securityContext:
  runAsNonRoot: true
  runAsUser: 1000
  runAsGroup: 1000
  fsGroup: 1000
{{- end }}
