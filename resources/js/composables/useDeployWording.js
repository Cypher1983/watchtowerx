// How a repository's deploy is worded, by the signal it ships by: a
// repository without GitHub deployments only merges, it does not deploy.
const VERBS = { deployment: 'Deployed', release: 'Released', merge: 'Merged' };

export function deployVerb(source) {
    return VERBS[source] ?? 'Deployed';
}
