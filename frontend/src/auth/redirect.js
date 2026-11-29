// Only the currently protected local destinations are accepted. Never redirect
// to an arbitrary URL supplied in a query parameter.
export function authReturnPath(search) {
  const target = new URLSearchParams(search).get('redirect') ?? '/'
  const unsafe = target.includes('\\') || Array.from(target).some((character) => character.charCodeAt(0) < 32)
  return !unsafe && /^\/(orders(?:\/[1-9][0-9]{0,9})?|checkout)(?:[?#].*)?$/.test(target) ? target : '/'
}
