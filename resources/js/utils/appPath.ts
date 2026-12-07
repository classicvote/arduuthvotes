const appBasePath = import.meta.env.BASE_URL.replace(/build\/?$/, '');

export function appPath(path: string): string {
    return `${appBasePath}${path.replace(/^\/+/, '')}`;
}
