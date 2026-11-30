import * as ImagePicker from "expo-image-picker";

/** Opens the camera (front for selfies) and returns the photo URI, or null if cancelled. */
export async function takePhoto(front = false): Promise<string | null> {
  const perm = await ImagePicker.requestCameraPermissionsAsync();
  if (!perm.granted) return null;

  const res = await ImagePicker.launchCameraAsync({
    mediaTypes: ["images"],
    quality: 0.7,
    cameraType: front ? ImagePicker.CameraType.front : ImagePicker.CameraType.back,
    allowsEditing: false,
  });

  return res.canceled ? null : res.assets[0].uri;
}

export async function pickPhoto(): Promise<string | null> {
  const res = await ImagePicker.launchImageLibraryAsync({ mediaTypes: ["images"], quality: 0.7 });
  return res.canceled ? null : res.assets[0].uri;
}
