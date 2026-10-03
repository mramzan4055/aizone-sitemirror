export const FIGMA_CAPABILITIES_2026_10_02 = Object.freeze({
  nativeGrid: true,
  gridTrackTypes: ['FIXED','FLEX','HUG'],
  horizontalAutoLayoutWrap: true,
  verticalAutoLayoutWrap: true,
  variableFonts: true,
  componentProperties: ['BOOLEAN','TEXT','INSTANCE_SWAP','VARIANT','SLOT'],
  slots: true,
  composedColorVariables: true,
  colorOpacityVariableScope: true,
  easingTimingVariables: true,
  richTextListsLinksParagraphs: true,
  motion: true,
  customAnimationStyles: true,
  imageScaleModes: ['FILL','FIT','CROP','TILE'],
  maskTypes: ['ALPHA','VECTOR','LUMINANCE']
});

export function assertSupportedImageScaleMode(mode) {
  if (!FIGMA_CAPABILITIES_2026_10_02.imageScaleModes.includes(mode)) throw new Error(`Unsupported Figma ImagePaint scaleMode: ${mode}`);
  return mode;
}
