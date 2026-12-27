import { signReleaseBuilds } from '../plugins/withReleaseSigning';

const template = `android {
    signingConfigs {
        debug {
            storeFile file('debug.keystore')
        }
    }
    buildTypes {
        debug {
            signingConfig signingConfigs.debug
        }
        release {
            // Caution! In production, you need to generate your own keystore file.
            signingConfig signingConfigs.debug
            minifyEnabled enableMinifyInReleaseBuilds
        }
    }
}
`;

const buildType = (gradle: string, name: string): string | undefined =>
    gradle.slice(gradle.indexOf('buildTypes {')).match(new RegExp(`^ {8}${name} \\{\\n[\\s\\S]*?^ {8}\\}`, 'm'))?.[0];

describe('release signing', () => {
    it('signs release builds with the upload key and debug builds with the debug key', () => {
        const gradle = signReleaseBuilds(template);

        expect(buildType(gradle, 'release')).toContain('signingConfig signingConfigs.release\n');
        expect(buildType(gradle, 'release')).not.toContain('signingConfigs.debug');
        expect(buildType(gradle, 'debug')).toContain('signingConfig signingConfigs.debug\n');
    });

    it('stops when the app template signs release builds in another way', () => {
        const changed = [
            template.replace('signingConfigs {', 'signing {'),
            template.replace(/signingConfig signingConfigs\.debug\n(?= +minify)/, ''),
            template.replace('        release {', '        production {'),
        ];

        for (const gradle of changed) {
            expect(gradle).not.toBe(template);
            expect(() => signReleaseBuilds(gradle)).toThrow('withReleaseSigning.ts');
        }
    });
});
