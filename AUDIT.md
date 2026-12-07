# Initial audit notes

This document records static findings from the current `master` snapshot and
the regression branch. Findings are not a substitute for runtime reproduction.

## Confirmed from source inspection

### Critical: JWT signatures are not verified

`KeycloakAccessToken::validateIdToken()` decodes the JWT payload and checks
expiration, issuer and audience. It does not verify the JWT signature, inspect
the signing algorithm against an allow-list, or use the configured realm public
key. A token with forged claims can therefore pass this method if its payload
contains the expected values.

The access-token parser is also used to read role claims. Those claims are
decoded, not cryptographically authenticated by this class.

### High: Keycloak user identifier is not populated

`KeycloakUser::__construct()` stores the email in `$attributes['email']`,
but `getKey()` and `getAuthIdentifier()` return the separate protected
property `$email`, which is never assigned. The model's authentication
identifier is therefore null for ordinary profiles.

### High: userinfo subject mismatch is ignored

`KeycloakService::getUserProfile()` calls `validateSub()` but does not check
its boolean return value. A mismatch between the ID token subject and the
userinfo subject does not cause the profile to be rejected.

### Medium: compact JWT parsing is not defensive

`KeycloakAccessToken::parseToken()` assumes that segment 1 exists and returns
the result of `json_decode()` without validating that it is an array. Malformed
tokens can emit warnings or return null instead of a predictable empty result.

### Medium: guard event uses the default facade guard

`KeycloakWebGuard::authenticate()` dispatches the Authenticated event using
`Auth::getDefaultDriver()` and `Auth()->user()`, rather than the user held by
this guard. This needs a regression test with multiple guards before changing
the implementation.

## Further tests required

- Verify JWT signatures using the OpenID discovery JWKS endpoint and enforce
  issuer, audience, expiry, allowed algorithms and key rotation.
- Reject userinfo when its `sub` differs from the ID token `sub`.
- Test refresh-token failure, malformed JSON, non-200 responses and network
  exceptions.
- Test one-time state consumption and callback error paths.
- Test guest role checks, empty role arguments and middleware any/all behavior.
- Test event payloads when a non-default guard is active.

## Scope

No production implementation fixes are included in this branch. Tests and
fixes should remain separate so each defect is demonstrated before it is
changed. The upstream `master` branch is not modified.
