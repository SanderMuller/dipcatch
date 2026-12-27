import { withAppBuildGradle, type ConfigPlugin } from 'expo/config-plugins';

const DEBUG_KEY = 'signingConfig signingConfigs.debug';

const SIGNING_CONFIG = `        release {
            if (findProperty('DIPCATCH_UPLOAD_STORE_FILE')) {
                storeFile file(findProperty('DIPCATCH_UPLOAD_STORE_FILE'))
                storePassword findProperty('DIPCATCH_UPLOAD_STORE_PASSWORD')
                keyAlias findProperty('DIPCATCH_UPLOAD_KEY_ALIAS')
                keyPassword findProperty('DIPCATCH_UPLOAD_KEY_PASSWORD')
            }
        }
`;

// `preReleaseBuild` runs before the slow part of a release build, and no debug build runs it.
const CHECK = `
def missingUploadKey = ['DIPCATCH_UPLOAD_STORE_FILE', 'DIPCATCH_UPLOAD_KEY_ALIAS', 'DIPCATCH_UPLOAD_STORE_PASSWORD', 'DIPCATCH_UPLOAD_KEY_PASSWORD'].findAll { !findProperty(it) }

if (missingUploadKey) {
    tasks.configureEach { task ->
        if (task.name == 'preReleaseBuild') {
            task.doFirst {
                throw new GradleException("This release build misses \${missingUploadKey.join(', ')}. Set them in ~/.gradle/gradle.properties.")
            }
        }
    }
}
`;

/**
 * Signs release builds with the upload key. The app template signs them with
 * the debug key, which Google Play refuses.
 */
export function signReleaseBuilds(buildGradle: string): string {
    const signingConfigs = /^ {4}signingConfigs \{\n/m;
    const releaseType = /^ {4}buildTypes \{\n[\s\S]*?^ {8}release \{\n[\s\S]*?^ {8}\}/m;
    const release = buildGradle.match(releaseType)?.[0];

    if (!signingConfigs.test(buildGradle) || release === undefined || release.split(DEBUG_KEY).length !== 3) {
        throw new Error('The app template signs release builds in another way now. Update plugins/withReleaseSigning.ts.');
    }

    // The first one belongs to the debug build.
    const at = release.lastIndexOf(DEBUG_KEY);
    const signed = `${release.slice(0, at)}signingConfig signingConfigs.release${release.slice(at + DEBUG_KEY.length)}`;

    return buildGradle.replace(release, () => signed).replace(signingConfigs, (start) => start + SIGNING_CONFIG) + CHECK;
}

const withReleaseSigning: ConfigPlugin = (config) =>
    withAppBuildGradle(config, (gradle) => {
        gradle.modResults.contents = signReleaseBuilds(gradle.modResults.contents);

        return gradle;
    });

export default withReleaseSigning;
