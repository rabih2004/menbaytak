// @ts-check
const { withSettingsGradle } = require("expo/config-plugins");

/**
 * Windows only: native C++ libraries (reanimated, etc.) are compiled in
 * node_modules/<lib>/android/.cxx, and CMake nests the full source path inside that folder.
 * From a project such as C:\wamp64\www\menbaytak\mobile this goes past the 260-character
 * Windows limit and the build fails with "ninja: error: mkdir(...)". Building those libraries
 * in a short folder (C:\mbcxx\<lib>) keeps every path well under the limit.
 * Override the folder with the RN_NATIVE_BUILD_DIR environment variable.
 *
 * Registered in settings.gradle (gradle.beforeProject) so it runs before any library reads
 * its native build settings; setting it later fails with "too late to set buildStagingDirectory".
 */
const MARKER = "// [men-baytak] short native build dir";

const snippet = `
${MARKER}
if (System.getProperty("os.name").toLowerCase().contains("windows")) {
  def nativeBuildRoot = System.getenv("RN_NATIVE_BUILD_DIR") ?: "\${System.getenv("SystemDrive") ?: "C:"}/mbcxx"
  gradle.beforeProject { p ->
    ["com.android.library", "com.android.application"].each { pluginId ->
      p.plugins.withId(pluginId) {
        p.android.externalNativeBuild.cmake.buildStagingDirectory = new File(nativeBuildRoot, p.name)
      }
    }
  }
}
`;

module.exports = function withShortNativeBuildDir(config) {
  return withSettingsGradle(config, (cfg) => {
    if (cfg.modResults.language === "groovy" && !cfg.modResults.contents.includes(MARKER)) {
      cfg.modResults.contents += snippet;
    }
    return cfg;
  });
};
