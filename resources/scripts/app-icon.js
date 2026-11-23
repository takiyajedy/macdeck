// Writes an app bundle's icon to a PNG.
//
//   osascript -l JavaScript app-icon.js /Applications/Safari.app /tmp/safari.png
//
// NSWorkspace is used rather than reading Contents/Resources/*.icns because
// many Apple apps (Safari, Notes) only ship an Assets.car and have no icns at
// all. TIFFRepresentation hands back the largest representation, 1024x1024,
// so the caller downsizes rather than upscaling.
ObjC.import('AppKit');

function run(argv) {
    if (argv.length < 2) {
        throw new Error('usage: app-icon.js <appPath> <outPng>');
    }

    const [appPath, outPath] = argv;

    const image = $.NSWorkspace.sharedWorkspace.iconForFile(appPath);

    if (!image || image.isNil()) {
        throw new Error('no icon for ' + appPath);
    }

    const rep = $.NSBitmapImageRep.imageRepWithData(image.TIFFRepresentation);
    const png = rep.representationUsingTypeProperties(
        4, // NSBitmapImageFileTypePNG
        $.NSDictionary.dictionary,
    );

    if (!png.writeToFileAtomically(outPath, true)) {
        throw new Error('could not write ' + outPath);
    }

    return outPath;
}
